<?php

namespace App\Http\Controllers;

use App\Exports\OrdersExport;
use App\Models\BookDecoration;
use App\Models\BookType;
use App\Models\Diploma;
use App\Models\DiscountCode;
use App\Models\Governorate;
use App\Models\Note;
use App\Models\Order;
use App\Models\SvgName;
use App\Models\University;
use App\Models\User;
use App\Models\UserImage;
use App\Services\CustomerOrderEditing;
use App\Services\GroupDispatch;
use App\Services\OrderDiscountChange;
use App\Services\OrderDiscountDetails;
use App\Support\ArabicNameNormalizer;
use App\Traits\LogesTechsIntegration;
use ArPHP\I18N\Arabic;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;

class OrderWebController extends Controller
{
    use LogesTechsIntegration;

    private const ORDER_NOTE_FIELDS = [
        'note', 'decoration_note', 'design_followup_note', 'notebook_followup_note',
        'binding_followup_note', 'delivery_followup_note',
    ];
    private const PRODUCT_FILTER_RULES = 'nullable|integer|min:1|exists:book_types,id,deleted_at,NULL';

    public function __construct(private readonly OrderDiscountDetails $discountDetails) {}

    public function index(Request $request)
    {
        $designers = User::whereIn('role', [User::ROLE_DESIGNER, User::ROLE_SUPERVISOR])
            ->orderBy('name')
            ->get(['id', 'name', 'role']);
        $discountCodes = DiscountCode::select('id', 'discount_code', 'code_name')
            ->orderBy('code_name')
            ->get();
        $bookTypes = BookType::orderBy('name_ar')->get(['id', 'name_ar', 'name_en']);
        $statusFilters = $this->getAllowedStatuses($request->user());
        $allowedStatuses = $statusFilters;
        unset($allowedStatuses[Order::STATUS_OUT_FOR_DELIVERY]);

        $status = $request->query('status');
        $initialStatus = is_string($status) && array_key_exists($status, $statusFilters) ? $status : '';
        $bookTypeId = filter_var($request->query('book_type_id'), FILTER_VALIDATE_INT);
        $initialBookType = $bookTypeId && $bookTypes->contains('id', $bookTypeId) ? $bookTypeId : null;
        $fromDashboard = $request->query('from') === 'dashboard';

        return view('admin.order.index', compact(
            'designers', 'allowedStatuses', 'discountCodes', 'statusFilters', 'initialStatus', 'fromDashboard',
            'bookTypes', 'initialBookType',
        ));
    }

    public function show($id)
    {
        /** @var \App\Models\User $authUser */
        $authUser = auth()->user();

        $order = Order::with([
            'discountCode',
            'bookType.colors',
            'bookColor',
            'governorate',
            'city',
            'area',
            'bookDesign',
            'bookDecoration',
            'customDecorationUpload',
            'customGiftUpload',
            'frontImage',
            'transparentPrinting',
            'svg',
            'notes.user',
            'designer',
            'university',
            'universityMajor',
            'diploma',
            'diplomaMajor',
            'deliveryUniversity',
        ])->findOrFail($id);

        $decorations = BookDecoration::orderBy('id')
            ->get(['id', 'name', 'image']);

        $designers = User::whereIn('role', [User::ROLE_DESIGNER, User::ROLE_SUPERVISOR])
            ->orderBy('name')
            ->get(['id', 'name', 'role']);

        // نحمل المصمم لو مش محمل
        $order->loadMissing('designer');

        $bookTypes = BookType::with('colors')->orderBy('name_ar')->get();
        $discountCodes = DiscountCode::orderBy('discount_code')->get(['id', 'discount_code', 'code_name']);
        $universities = University::with('majors')->orderBy('name')->get(['id', 'name']);
        $diplomas = Diploma::with('majors')->orderBy('name')->get(['id', 'name']);
        $governorates = Governorate::where('is_active', true)->get(['id', 'name_ar', 'name_en']);

        $cities = $order->governorate_id
            ? \App\Models\City::where('governorate_id', $order->governorate_id)->get(['id', 'name_ar', 'name_en'])
            : collect();

        $areas = $order->city_id
            ? \App\Models\Area::where('city_id', $order->city_id)->get(['id', 'name_ar', 'name_en'])
            : collect();

        $designerIsAssigned = ! is_null($order->designer_id);
        $designerIsCurrentUser = $designerIsAssigned && (int) $order->designer_id === (int) $authUser->id;
        $customDesignImages = $order->customDesignImagesFromIds();
        $customDesignImages = $customDesignImages->map(function ($img) {
            $img->resolved_url = $this->resolveImageUrl($img->image_path ?? null);

            return $img;
        });

        // =========================
        // 🔹 1) SVG الخاص بالاسم العربي
        // =========================
        $svgCodeForName = $this->resolveNameSvg($order->username_ar ?? null, $order->id);

        // =========================
        // 🔹 2) إعداد Config الحالات
        // =========================
        $statusConfig = $this->getAllowedStatuses($authUser);
        unset($statusConfig['out_for_delivery']);

        // الهيدر
        $currentStatusHeader = $statusConfig[$order->status] ?? [
            'class' => 'status-unknown',
            'label' => $order->status,
        ];

        $canChangeStatusHeader = true;

        $canChangeDesignerHeader = $authUser->canManageOrders()
            || ($authUser->isDesigner() && (! $order->designer_id || $designerIsCurrentUser));

        $designerNameHeader = $order->designer->name ?? 'غير معيّن';

        if ($order->discountCode && $order->discountCode->code_name) {
            $groupNameHeader = $order->discountCode->code_name;
        } elseif ($order->discountCode) {
            $groupNameHeader = $order->discountCode->discount_code;
        } else {
            $groupNameHeader = null;
        }

        $graduateNameHeader = $order->username_ar ?? 'غير متوفر';

        // =========================
        // 🔹 3) تبويب "معلومات الخريج"
        // =========================

        $currentStatus = $statusConfig[$order->status] ?? [
            'class' => 'status-unknown',
            'label' => $order->status,
        ];

        $canChangeStatus = $canChangeStatusHeader;

        $designerName = $order->designer->name ?? 'غير معيّن';
        $designerInitial = $designerName ? mb_substr($designerName, 0, 1, 'UTF-8') : null;

        // صورة التصميم المختار + العنوان
        [$designImagePath, $designTitle] = $this->resolveDesignImage($order);

        // معلومات الـ SVG لعبارة الدفتر
        $svgRecord = $order->svg;
        if (! $svgRecord && $order->svg_title) {
            $svgRecord = \App\Models\Svg::where('title', $order->svg_title)->first();
            if (! $svgRecord) {
                $svgRecord = \App\Models\Svg::where('svg_code', 'LIKE', '%' . $order->svg_title . '%')->first();
            }
        }
        $hasSvg = (bool) ($svgRecord && $svgRecord->svg_code);
        $svgTitle = $svgRecord->title ?? $order->svg_title ?? null;

        // صور الخريج (تصميم آخر + أمامية + خلفيات)
        $frontSrc = $this->resolveImageUrl(optional($order->frontImage)->image_path);
        $anotherSrc = $customDesignImages->first()->resolved_url ?? null;

        $backImages = $order->back_images ?? collect();
        $backImages = $backImages->map(function ($img) {
            $img->resolved_url = $this->resolveImageUrl($img->image_path ?? null);

            return $img;
        });

        // =========================
        // 🔹 4) تبويب "الدفتر من الداخل"
        // =========================

        $internalImages = $order->additionalImagesFromIds();
        $internalImagesCount = $internalImages ? $internalImages->count() : 0;

        $finalDesignSvg = $this->buildFinalDesignSvg($order, $internalImagesCount);
        $decorationDesignSvg = $this->buildDecorationSvg($order, $internalImagesCount);

        $internalImages = $internalImages->map(function ($img) {
            $img->resolved_url = $this->resolveImageUrl($img->image_path ?? null);

            return $img;
        });

        $transparentImage = $this->resolveImageUrl(
            optional($order->transparentPrinting)->image_path
        );

        // للزخرفة نستخدم نفس التخزين كما هو (لو عندك pattern معيّن للـ path ممكن تستخدم resolveImageUrl هنا أيضًا)
        $decorationImage = $order->bookDecoration->image ?? null;

        $giftTitleInternal = $order->gift_title;
        $giftTypeInternal = $order->gift_type ?? 'default';

        // =========================
        // 🔹 5) تبويب "تجليد الدفتر"
        // =========================

        $bindingInternalImages = $internalImages;
        $internalImagesCountBinding = $internalImagesCount;

        $pagesCount = $order->pages_number ?? 0;
        $giftTitleBinding = $order->gift_title;
        $giftTypeBinding = $order->gift_type ?? 'default';
        $transparentImagePath = $transparentImage;

        // نص الإهداء الموحّد
        $defaultGiftText = config('app.default_gift_text', 'نص الإهداء الموحّد يوضع هنا...');

        // =========================
        // 🚨 8) نظام تنبيهات خصم المجموعات 🚨
        // =========================
        $groupWarning = null;

        if ($order->discountCode && $order->discountCode->is_group) {
            // Group progress must never recalculate the saved order price.
            $group = $this->discountDetails->groupStats($order->discountCode);
            if ($group['incomplete'] && $order->group_pricing_batch_id === null) {
                $groupWarning = array_merge($order->pricingSummary(), [
                    'applied_plan' => $order->discountCode->plan?->title ?? ($order->discountCode->code_name ?: $order->discountCode->discount_code),
                    'current_count' => $group['count'],
                    'required_count' => $group['required'],
                ]);
            }
        }
        // =========================
        // 🔹 7) تمرير كل شيء للـ View
        // =========================

        return view('admin.order.show', [
            'order' => $order,
            'bookTypes' => $bookTypes,
            'discountCodes' => $discountCodes,
            'universities' => $universities,
            'diplomas' => $diplomas,
            'decorations' => $decorations,
            'designers' => $designers,

            'canEditOrderDetails' => $authUser->canEditOrderDetails(),
            'designerIsAssigned' => $designerIsAssigned,
            'designerIsCurrentUser' => $designerIsCurrentUser,

            // SVG للاسم
            'svgCodeForName' => $svgCodeForName,

            // Config الحالات
            'statusConfigHeader' => $statusConfig,
            'statusConfig' => $statusConfig,
            'currentStatusHeader' => $currentStatusHeader,
            'canChangeStatusHeader' => $canChangeStatusHeader,
            'canChangeDesignerHeader' => $canChangeDesignerHeader,
            'designerNameHeader' => $designerNameHeader,
            'groupNameHeader' => $groupNameHeader,
            'graduateNameHeader' => $graduateNameHeader,

            // تبويب "معلومات الخريج"
            'currentStatus' => $currentStatus,
            'canChangeStatus' => $canChangeStatus,
            'designerName' => $designerName,
            'designerInitial' => $designerInitial,
            'designImagePath' => $designImagePath,
            'designTitle' => $designTitle,
            'hasSvg' => $hasSvg,
            'svgTitle' => $svgTitle,
            'svgRecord' => $svgRecord ?? null,
            'frontSrc' => $frontSrc,
            'anotherSrc' => $anotherSrc,
            'backImages' => $backImages,

            // تبويب "الدفتر من الداخل"
            'internalImages' => $internalImages,
            'internalImagesCount' => $internalImagesCount,
            'transparentImage' => $transparentImage,
            'decorationImage' => $decorationImage,
            'giftTitleInternal' => $giftTitleInternal,
            'giftTypeInternal' => $giftTypeInternal,

            // تبويب "تجليد الدفتر"
            'bindingInternalImages' => $bindingInternalImages,
            'internalImagesCountBinding' => $internalImagesCountBinding,
            'pagesCount' => $pagesCount,
            'giftTitleBinding' => $giftTitleBinding,
            'giftTypeBinding' => $giftTypeBinding,
            'transparentImagePath' => $transparentImagePath,

            // نص الإهداء الموحّد
            'defaultGiftText' => $defaultGiftText,
            'customDesignImages' => $customDesignImages,

            'governorates' => $governorates,
            'cities' => $cities,
            'areas' => $areas,
            'groupWarning' => $groupWarning,
            'finalDesignSvg' => $finalDesignSvg,
            'decorationDesignSvg' => $decorationDesignSvg,
        ]);
    }

    /**
     * عرض وطباعة فاتورة الطلب بصيغة PDF.
     */
    public function invoice($id)
    {
        $order = Order::with([
            'discountCode',
            'bookType',
            'bookColor',
            'governorate',
            'city',
            'area',
            'bookDesign',
            'bookDecoration',
            'designer',
            'university',
            'universityMajor',
            'diploma',
            'diplomaMajor',
            'deliveryUniversity',
        ])->findOrFail($id);

        $statusConfig = $this->statusConfig();
        $statusLabel = $statusConfig[$order->status]['label'] ?? $order->status;
        $statusClass = $statusConfig[$order->status]['class'] ?? 'badge-secondary';

        return view('admin.order.invoice', compact('order', 'statusLabel', 'statusClass'));
    }

    private function statusConfig(): array
    {
        return [
            'new_order' => [
                'class' => 'status-new-order bg-primary text-white p-1 rounded',
                'label' => 'طلب جديد',
            ],
            Order::STATUS_POSTPONED => [
                'class' => 'status-postponed',
                'label' => 'مؤجل',
            ],
            'needs_modification' => [
                'class' => 'status-needs-modification bg-danger text-white p-1 rounded',
                'label' => 'يوجد تعديل',
            ],
            'Pending' => [
                'class' => 'status-pending',
                'label' => 'تم التصميم',
            ],
            'Completed' => [
                'class' => 'status-completed',
                'label' => 'تم الاعتماد',
            ],
            'preparing' => [
                'class' => 'status-preparing',
                'label' => 'قيد التجهيز',
            ],
            'Printed' => [
                'class' => 'status-printed bg-primary text-white p-1 rounded',
                'label' => 'تم الطباعة',
            ],
            'Received' => [
                'class' => 'status-received',
                'label' => 'تم التسليم',
            ],
            'out_for_delivery' => [
                'class' => 'status-soft-warning',
                'label' => 'خرج مع التوصيل',
            ],
            'returned' => [
                'class' => 'status-soft-orange',
                'label' => 'مرتجع',
            ],
            'Canceled' => [
                'class' => 'status-canceled',
                'label' => 'رفض الإستلام',
            ],
        ];
    }

    /**
     * إرجاع الحالات المسموحة (متاحة للجميع كما تظهر للمدير).
     */
    private function getAllowedStatuses($user = null): array
    {
        return $this->statusConfig();
    }

    /**
     * Fetch orders for DataTable (server-side).
     */
    public function fetchOrders(Request $request)
    {
        $filters = $request->validate(['book_type_id' => self::PRODUCT_FILTER_RULES]);
        $perPage = $request->input('length', 100);
        $page = ($request->input('start', 0) / max($perPage, 1)) + 1;

        $columnIndex = $request->input('order.0.column');
        $columnDataKey = $request->input('columns')[$columnIndex]['data'] ?? 'id';
        $sortDirection = $request->input('order.0.dir') ?? 'desc';

        $columnMap = [
            'id' => 'id',
            'data' => 'created_at',
            'status' => 'status',
            'designer' => 'designer_id',
            'username' => 'username_ar',
            'order' => 'book_type_id',
            'governorate' => 'governorate',
            'address' => 'address',
            'school_name' => 'university_id',
            'phone' => 'user_phone_number',
            'phone2' => 'delivery_number_two',
            'price' => 'final_price_with_discount',
            'actions' => 'id',
        ];

        $sortColumn = $columnMap[$columnDataKey] ?? 'id';

        $searchValue = $request->input('search.value');
        $statusFilter = $request->input('status');
        $additivesFilter = $request->input('additives'); // with_additives / with_out_additives
        $dateFrom = $request->input('date_from');
        $dateTo = $request->input('date_to');
        $designerFilter = $request->input('designer_id');
        $codeNameFilter = $request->input('code_name');

        $query = Order::with([
            'discountCode.plan',
            'bookType',
            'bookDesign',
            'frontImage',
            'transparentPrinting',
            'designer',
            'deliveryUniversity',
            'university',
            'diploma',
            'governorate',
            'city',
        ])->withExists(['notes' => fn ($notes) => $notes->where('content', '<>', '')]);

        $authUser = auth()->user();
        if ($authUser->isDesigner() && ! $authUser->canManageOrders()) {
            if ($request->query('from') === 'dashboard' && is_string($statusFilter)
                && array_key_exists($statusFilter, $this->statusConfig())) {
                $query->visibleOnDashboard($authUser);
            } else {
                $query->whereNotIn('status', [Order::STATUS_PREPARING, Order::STATUS_OUT_FOR_DELIVERY]);
            }
            if ($authUser->isPenalized()) {
                $query->where(function ($q) {
                    $q->whereNotNull('designer_id')
                        ->orWhere('status', '!=', 'new_order');
                });
            }
        }

        if (! empty($designerFilter)) {
            if ($designerFilter === 'unassigned') {
                $query->whereNull('designer_id'); // للبحث عن الطلبات غير المسندة لأحد
            } else {
                $query->where('designer_id', $designerFilter);
            }
        }

        // 🔎 بحث عام
        if (! empty($searchValue)) {
            $query->where(function ($query) use ($searchValue) {
                $query->where('username_ar', 'like', "%{$searchValue}%")
                    ->orWhere('username_en', 'like', "%{$searchValue}%")
                    ->orWhereHas('governorate', function ($q) use ($searchValue) { // ✅ التعديل الصح
                        $q->where('name_ar', 'like', "%{$searchValue}%")
                            ->orWhere('name_en', 'like', "%{$searchValue}%");
                    })
                    ->orWhereHas('city', function ($q) use ($searchValue) {
                        $q->where('name_ar', 'like', "%{$searchValue}%")
                            ->orWhere('name_en', 'like', "%{$searchValue}%");
                    })
                    ->orWhereHas('university', function ($q) use ($searchValue) {
                        $q->where('name', 'like', "%{$searchValue}%");
                    })
                    ->orWhereHas('diploma', function ($q) use ($searchValue) {
                        $q->where('name', 'like', "%{$searchValue}%");
                    })
                    ->orWhereHas('deliveryUniversity', function ($q) use ($searchValue) {
                        $q->where('name', 'like', "%{$searchValue}%");
                    })
                    ->orWhere('user_phone_number', 'like', "%{$searchValue}%")
                    ->orWhere('delivery_number_two', 'like', "%{$searchValue}%")
                    ->orWhere('status', 'like', "%{$searchValue}%")
                    ->orWhere('final_price_with_discount', 'like', "%{$searchValue}%");
            });
        }

        // 🎯 فلتر الحالة
        if (! empty($statusFilter)) {
            $query->where('status', $statusFilter);
        }

        if (isset($filters['book_type_id'])) {
            $query->where('book_type_id', $filters['book_type_id']);
        }

        // 🟡 فلتر الإضافات
        if ($additivesFilter === 'with_additives') {
            $query->where('is_with_additives', true);
        } elseif ($additivesFilter === 'with_out_additives') {
            $query->where(function ($q) {
                $q->where('is_with_additives', false)
                    ->orWhereNull('is_with_additives');
            });
        }

        // 📅 فلاتر التاريخ
        if (! empty($dateFrom)) {
            $query->whereDate('created_at', '>=', $dateFrom);
        }
        if (! empty($dateTo)) {
            $query->whereDate('created_at', '<=', $dateTo);
        }
        if (! empty($codeNameFilter)) {
            $query->whereHas('discountCode', function ($q) use ($codeNameFilter) {
                $q->where('code_name', $codeNameFilter)
                    ->orWhere('discount_code', $codeNameFilter);
            });
        }
        $duplicatePhones = Order::select('user_phone_number')
            ->whereNotNull('user_phone_number')
            ->where('user_phone_number', '!=', '')
            ->groupBy('user_phone_number')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('user_phone_number')
            ->toArray();

        // ⬇ ترتيب + Pagination
        $orders = $query
            ->orderBy($sortColumn, $sortDirection)
            ->paginate($perPage, ['*'], 'page', $page);

        $discountsByOrder = $this->discountDetails->forOrders($orders->getCollection());
        $formattedOrders = $orders->getCollection()->map(function ($order) use ($duplicatePhones, $discountsByOrder) {
            // ⏱️ معالجة التاريخ بأمان
            try {
                $createdAt = $order->created_at
                    ? ($order->created_at instanceof \Carbon\Carbon
                        ? $order->created_at->timezone('Asia/Amman')
                        : \Carbon\Carbon::parse($order->created_at)->timezone('Asia/Amman'))
                    : null;
            } catch (\Throwable $e) {
                $createdAt = null;
            }

            $createdAtFormatted = $createdAt
                ? $createdAt->format('d-m-Y, h:i A')
                : '';

            $statusDiff = $createdAt
                ? $createdAt->diffForHumans()
                : '';

            // 🎓 الجامعة أو الدبلوم / الكلية (مع دعم جامعة التوصيل)
            $institution = null;
            if ($order->diploma) {
                $institution = [
                    'type' => 'diploma',
                    'name' => $order->diploma->name,
                    'label' => 'كلية / دبلوم',
                ];
            } elseif ($order->university) {
                $institution = [
                    'type' => 'university',
                    'name' => $order->university->name,
                    'label' => 'جامعة',
                ];
            } elseif ($order->delivery_target === 'university' && $order->deliveryUniversity) {
                $institution = [
                    'type' => 'delivery_university',
                    'name' => $order->deliveryUniversity->name,
                    'label' => 'جامعة التوصيل',
                ];
            }

            return [
                'id' => $order->id,
                'data' => $createdAtFormatted,
                'status_created_diff' => $statusDiff,

                'username' => $order->username_ar,
                'customer_edited_at' => $order->customer_edited_at?->toIso8601String(),
                'order' => $order->bookType?->name_ar ?? '',
                'governorate' => $order->governorate,
                'city' => $order->city?->name_ar ?? '',
                'address' => $order->address,
                'delivery_target' => $order->delivery_target,

                // الجامعة أو الدبلوم
                'institution' => $institution,
                'school_name' => $institution['name'] ?? '',

                'phone' => $order->user_phone_number,
                'phone2' => $order->delivery_number_two,
                'status' => $order->status,
                'price' => $order->final_price_with_discount,

                'has_notes' => $order->hasInternalNotes(),
                'has_internal_notes' => $order->hasInternalNotes(),
                'is_duplicate' => in_array($order->user_phone_number, $duplicatePhones, true),
                'is_with_additives' => (bool) $order->is_with_additives,

                'designer' => $order->designer ? [
                    'id' => $order->designer->id,
                    'name' => $order->designer->name,
                ] : null,

                'discount_info' => $discountsByOrder[$order->id] ?? null,

                'actions' => view('admin.order.partials.actions', compact('order'))->render(),
            ];
        });

        return response()->json([
            'draw' => $request->input('draw'),
            'recordsTotal' => Order::count(),
            'recordsFiltered' => $orders->total(),
            'data' => $formattedOrders,
        ]);
    }

    public function updateStatus(Request $request)
    {
        $request->validate([
            'id' => 'required|exists:orders,id',
            'status' => ['required', Rule::in(array_keys($this->statusConfig()))],
            'shipment_confirmation' => 'nullable|string|size:64',
        ]);

        /** @var \App\Models\User $user */
        $user = $request->user();
        $order = Order::with('designer')->findOrFail($request->id); // جلبنا الديزاينر مع الطلب

        // 🛡️ التحقق من الحالة المسموحة
        $allowedStatuses = $this->getAllowedStatuses($user);
        if (! array_key_exists($request->status, $allowedStatuses)) {
            return response()->json([
                'success' => false,
                'message' => 'غير مصرح لك بتغيير الحالة إلى هذه القيمة.',
            ], 403);
        }

        $newStatus = $request->status;
        if ($newStatus === Order::STATUS_RECEIVED) app(\App\Services\GroupPricing::class)->assertDispatchable($order);

        if ($newStatus === Order::STATUS_OUT_FOR_DELIVERY && $order->isCanceled()) {
            return response()->json([
                'success' => false,
                'message' => 'لا يمكن ترحيل طلب ملغى إلى شركة التوصيل.',
            ], 422);
        }

        if ($newStatus === Order::STATUS_OUT_FOR_DELIVERY && $order->isGroupOrder()) {
            abort_unless($user->canManageOrders() || $user->isPrinter(), 403);
            $shipment = app(GroupDispatch::class)->dispatch($order, $request->input('shipment_confirmation'));

            return response()->json(
                ['success' => true, 'status' => $newStatus] + $this->statusConfig()[$newStatus] + $shipment
            );
        }

        // 🛡️ حماية: منع المصمم من التغيير إلى "قيد التجهيز" إذا لم يرفع الملفات
        if ($newStatus === 'preparing') {
            $missingFiles = [];

            if (! $order->designer_design_file) {
                $missingFiles[] = 'صورة تصميم الدفتر النهائي';
            }

            if ($order->hasDecoration() && ! $order->designer_decoration_file) {
                $missingFiles[] = 'صورة الزخرفة';
            }

            // فحص الإهداء المخصص
            if ($order->gift_type === 'custom' && ! $order->designer_gift_file) {
                $missingFiles[] = 'صورة الإهداء المخصص';
            }

            // فحص عدد الصور الداخلية (يجب أن يتطابق مع ما أرسله المستخدم)
            $userInternalCount = $order->additionalImagesFromIds()->count();
            $designerInternalCount = is_array($order->designer_internal_files) ? count($order->designer_internal_files) : 0;

            if ($userInternalCount > 0 && $designerInternalCount !== $userInternalCount) {
                $missingFiles[] = "الصور الداخلية (طلب العميل $userInternalCount صورة، وأنت رفعت $designerInternalCount صورة)";
            }

            // إذا في ملفات ناقصة، نرجع Error للفرونت إيند
            if (! empty($missingFiles)) {
                return response()->json([
                    'success' => false,
                    'message' => "عذراً، لا يمكنك تغيير الحالة إلى 'قيد التجهيز'. يرجى رفع الملفات التالية في تبويب تجليد الدفتر:\n- " . implode("\n- ", $missingFiles),
                ], 422);
            }
        }

        // ✅ الحالات اللي نعتبر عندها شغل المصمم "منجَز"
        $designerDoneStatuses = [
            'Received',         // تم التسليم
            'out_for_delivery', // خرج مع التوصيل
            'returned',         // مرتجع
            'Canceled',         // رفض الإستلام
            'preparing',        // قيد التجهيز
            'Printed',          // تم الطباعة
        ];

        // تحديث حالة الطلب وموعد الخروج للتوصيل
        $order->status = $newStatus;

        // 🚀 السحر هون: ترحيل الطلب لشركة التوصيل إذا تغيرت الحالة
        if ($newStatus === Order::STATUS_OUT_FOR_DELIVERY) {
            $failure = $this->withLockedIndividualShipment($order, function (Order $current) {
                if (! $current->governorate_id || ! $current->city_id || ! $current->area_id) {
                    return response()->json([
                        'success' => false,
                        'message' => 'لا يمكن ترحيل الطلب! يرجى تحديث "معلومات التوصيل" (المحافظة، المدينة، المنطقة) أولاً.',
                    ], 422);
                }

                if (empty($current->logestechs_order_id)) {
                    $shipment = $this->dispatchOrderToLogesTechs($current);
                    if (! $shipment['success']) {
                        return response()->json([
                            'success' => false,
                            'message' => "رفضت شركة التوصيل الطلب، ولم يتم تغيير الحالة.\nالسبب: " . $shipment['message'],
                        ], 422);
                    }
                    $current->logestechs_order_id = $shipment['data']['id'] ?? null;
                }

                $current->status = Order::STATUS_OUT_FOR_DELIVERY;
                $current->dispatched_at = now();
                $this->markDesignerDone($current);
                $current->save();

                return null;
            });
            if ($failure) return $failure;
        } elseif ($newStatus === Order::STATUS_COMPLETED) {
            $this->approveOrders([$order->id], $user);
        } else {
            if (in_array($newStatus, $designerDoneStatuses, true)) {
                $this->markDesignerDone($order);
            }
            $order->save();
        }

        // نستخدم نفس الـ statusConfig عشان الكلاسات تتطابق مع الـ CSS
        $statusConfig = $this->statusConfig();

        $cfg = $statusConfig[$order->status] ?? [
            'class' => 'status-unknown',
            'label' => $order->status,
        ];

        return response()->json([
            'success' => true,
            'status' => $order->status,
            'label' => $cfg['label'],
            'class' => $cfg['class'],
        ]);
    }

    private function withLockedIndividualShipment(Order $order, Closure $dispatch): ?JsonResponse
    {
        // Keep the coupon and amount stable until the carrier response is recorded.
        return DB::transaction(function () use ($order, $dispatch) {
            $discount = $order->discount_code_id
                ? DiscountCode::lockForUpdate()->find($order->discount_code_id)
                : null;
            $current = Order::lockForUpdate()->findOrFail($order->id);
            abort_if((int) $current->discount_code_id !== (int) $order->discount_code_id || $discount?->is_group, 409,
                'تغيّر كود خصم الطلب. حدّث الصفحة وراجع بيانات الشحن.');
            $current->setRelation('discountCode', $discount);
            if ($current->isCanceled()) {
                return response()->json(['success' => false, 'message' => 'لا يمكن ترحيل طلب ملغى إلى شركة التوصيل.'], 422);
            }

            return $dispatch($current);
        });
    }

    private function approveOrders(array $orderIds, User $actor): void
    {
        DB::transaction(function () use ($orderIds, $actor) {
            $codeIds = Order::whereKey($orderIds)->whereNotNull('discount_code_id')->pluck('discount_code_id')->unique();
            if ($codeIds->isNotEmpty()) {
                DiscountCode::whereKey($codeIds)->orderBy('id')->lockForUpdate()->get();
            }
            $orders = Order::with('designer')->whereKey($orderIds)->orderBy('id')->lockForUpdate()->get();
            $editing = app(CustomerOrderEditing::class);

            foreach ($orders as $order) {
                $order->status = Order::STATUS_COMPLETED;
                $this->markDesignerDone($order);
                $editing->saveWithPermission($order, false, $actor);
            }
        }, 3);
    }

    private function markDesignerDone(Order $order): void
    {
        $order->designer_done = true;
        $order->designer_done_at ??= now();
        $order->designer_commission = $this->calculateDesignerCommission($order);
    }

    private function calculateDesignerCommission(Order $order): float
    {
        return $order->calculateCommissionAmount();
    }

    /**
     * Move a single order to the trash (admins and supervisors).
     */
    public function destroy($id)
    {
        /** @var \App\Models\User $user */
        $user = auth()->user();

        if (! $user->canDeleteOrders()) {
            return response()->json([
                'success' => false,
                'message' => 'غير مصرح لك بحذف الطلبات.',
            ], 403);
        }

        $order = Order::findOrFail($id);
        $order->delete();

        return response()->json([
            'success' => true,
            'message' => 'تم إرسال الطلب إلى سلة المحذوفات!',
        ]);
    }

    /**
     * Bulk soft-delete multiple orders (admins and supervisors).
     */
    public function bulkDelete(Request $request)
    {
        /** @var \App\Models\User $user */
        $user = auth()->user();

        if (! $user->canDeleteOrders()) {
            return response()->json([
                'success' => false,
                'message' => 'غير مصرح لك بحذف الطلبات.',
            ], 403);
        }

        $request->validate([
            'order_ids' => 'required|array',
            'order_ids.*' => 'required|exists:orders,id',
        ]);

        $orderIds = $request->input('order_ids', []);
        Order::whereIn('id', $orderIds)->get()->each(fn ($o) => $o->delete());

        return response()->json([
            'success' => true,
            'message' => 'تم إرسال '.count($orderIds).' طلب إلى سلة المحذوفات.',
            'deleted_count' => count($orderIds),
        ]);
    }

    /**
     * Show the trashed orders page (admin only).
     */
    public function trashedOrders()
    {
        abort_unless(auth()->user()->isAdmin(), 403);

        return view('admin.order.trashed');
    }

    /**
     * AJAX data source for the trashed orders DataTable (admin only).
     */
    public function fetchTrashedOrders(Request $request)
    {
        if (! auth()->user()->isAdmin()) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $perPage = $request->input('length', 10);
        $page    = ($request->input('start', 0) / max($perPage, 1)) + 1;
        $search  = $request->input('search.value');

        $query = Order::onlyTrashed()->with(['bookType', 'designer']);

        if (! empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('id', 'like', "%{$search}%")
                  ->orWhere('username_ar', 'like', "%{$search}%")
                  ->orWhere('username_en', 'like', "%{$search}%")
                  ->orWhere('user_phone_number', 'like', "%{$search}%");
            });
        }

        $orders = $query->orderBy('deleted_at', 'desc')->paginate($perPage, ['*'], 'page', $page);

        $data = $orders->getCollection()->map(function ($order) {
            return [
                'id'         => $order->id,
                'username'   => $order->username_ar,
                'phone'      => $order->user_phone_number,
                'order_type' => $order->bookType?->name_ar ?? '—',
                'status'     => $order->status,
                'designer'   => $order->designer?->name ?? 'غير معيّن',
                'created_at' => $order->created_at?->timezone('Asia/Amman')->format('d-m-Y'),
                'deleted_at' => $order->deleted_at?->timezone('Asia/Amman')->format('d-m-Y, h:i A'),
                'price'      => $order->final_price_with_discount,
            ];
        });

        return response()->json([
            'draw'            => (int) $request->input('draw'),
            'recordsTotal'    => $orders->total(),
            'recordsFiltered' => $orders->total(),
            'data'            => $data,
        ]);
    }

    /**
     * Restore a single soft-deleted order (admin only).
     */
    public function restore($id)
    {
        if (! auth()->user()->isAdmin()) {
            return response()->json(['success' => false, 'message' => 'غير مصرح لك.'], 403);
        }

        $order = Order::onlyTrashed()->findOrFail($id);
        $order->restore();

        return response()->json(['success' => true, 'message' => 'تم استعادة الطلب #'.$id.' بنجاح!']);
    }

    /**
     * Permanently delete a single trashed order (admin only).
     */
    public function forceDestroy($id)
    {
        if (! auth()->user()->isAdmin()) {
            return response()->json(['success' => false, 'message' => 'غير مصرح لك.'], 403);
        }

        $order = Order::onlyTrashed()->findOrFail($id);
        $this->cleanupOrderRelatedData($order);
        $order->forceDelete();

        return response()->json(['success' => true, 'message' => 'تم الحذف النهائي للطلب #'.$id.'!']);
    }

    /**
     * Bulk restore trashed orders (admin only).
     */
    public function bulkRestore(Request $request)
    {
        if (! auth()->user()->isAdmin()) {
            return response()->json(['success' => false, 'message' => 'غير مصرح لك.'], 403);
        }

        $request->validate(['order_ids' => 'required|array', 'order_ids.*' => 'integer']);

        $count = \Illuminate\Support\Facades\DB::transaction(function () use ($request) {
            $codes = Order::onlyTrashed()->whereIn('id', $request->order_ids)->pluck('discount_code_id')->filter()->unique();
            \App\Models\DiscountCode::whereIn('id', $codes)->orderBy('id')->lockForUpdate()->get();
            $orders = Order::onlyTrashed()->whereIn('id', $request->order_ids)->get();
            foreach ($orders as $order) $order->restore();
            return $orders->count();
        }, 3);

        return response()->json(['success' => true, 'message' => "تم استعادة {$count} طلب بنجاح!"]);
    }

    /**
     * Bulk permanently delete trashed orders (admin only).
     */
    public function bulkForceDelete(Request $request)
    {
        if (! auth()->user()->isAdmin()) {
            return response()->json(['success' => false, 'message' => 'غير مصرح لك.'], 403);
        }

        $request->validate(['order_ids' => 'required|array', 'order_ids.*' => 'integer']);

        $orders = Order::onlyTrashed()->whereIn('id', $request->order_ids)->get();
        foreach ($orders as $order) {
            $this->cleanupOrderRelatedData($order);
            $order->forceDelete();
        }

        return response()->json(['success' => true, 'message' => "تم الحذف النهائي لـ {$orders->count()} طلب!"]);
    }

    /**
     * Bulk update status for multiple orders.
     */
    public function bulkUpdateStatus(Request $request)
    {
        /** @var \App\Models\User $user */
        $user = auth()->user();

        // Only admins, supervisors, and printers can do this.
        if (! $user->canManageOrders() && ! $user->isPrinter()) {
            return response()->json(['success' => false, 'message' => 'غير مصرح لك بتغيير الحالة.'], 403);
        }

        $request->validate([
            'order_ids'        => 'required|array',
            'order_ids.*'      => 'required|exists:orders,id',
            'status'           => 'required|string',
            'skip_logestechs'  => 'sometimes|boolean',
            'shipment_confirmation' => 'nullable|string|size:64',
        ]);

        $status          = $request->input('status');
        $orderIds        = $request->input('order_ids', []);
        $skipLogestechs  = (bool) $request->input('skip_logestechs', false);

        // فقط الأدمن يقدر يتجاوز شركة التوصيل
        if ($skipLogestechs && ! $user->isAdmin()) {
            return response()->json(['success' => false, 'message' => 'فقط المدير يمكنه تجاوز شركة التوصيل.'], 403);
        }

        // Validate if the user is allowed to set this specific status
        $allowed = $this->getAllowedStatuses($user);
        if (! array_key_exists($status, $allowed)) {
            return response()->json(['success' => false, 'message' => 'غير مصرح لك بتعيين هذه الحالة.'], 403);
        }

        // 🚀 إضافة اللوجيك الخاص بإلغاء الشحنة من شركة التوصيل
        if ($status === 'Canceled') {
            // جلب أرقام بوليصات الشحن الفريدة للطلبات المحددة
            $ordersToCancel    = Order::whereIn('id', $orderIds)->whereNotNull('logestechs_order_id')->get();
            $uniqueShipmentIds = $ordersToCancel->pluck('logestechs_order_id')->unique()->filter();

            foreach ($uniqueShipmentIds as $shipmentId) {
                $cancelResponse = $this->cancelLogesTechsShipment($shipmentId);

                if (! $cancelResponse['success']) {
                    return response()->json([
                        'success' => false,
                        'message' => 'تعذر إلغاء الشحنة (' . $shipmentId . ') لدى شركة التوصيل! لم يتم تغيير الحالة. السبب: ' . $cancelResponse['message'],
                    ], 422);
                }
            }
        }

        if ($status === Order::STATUS_RECEIVED) {
            foreach (Order::whereIn('id', $orderIds)->get() as $candidate) app(\App\Services\GroupPricing::class)->assertDispatchable($candidate);
        }
        $updateData = ['status' => $status];
        if ($status === Order::STATUS_OUT_FOR_DELIVERY) {
            $orders = Order::with('discountCode')->whereIn('id', $orderIds)->notCanceled()->get();

            if ($orders->isEmpty()) {
                return response()->json([
                    'success' => false,
                    'message' => 'لا توجد طلبات غير ملغاة لترحيلها.',
                ], 422);
            }

            if ($orders->contains(fn (Order $order) => $order->isGroupOrder())) {
                $selected = $orders->find(reset($orderIds)) ?? $orders->first();
                abort_if($skipLogestechs, 422, 'إرسال دفعة جماعية يتطلب بوليصة من شركة التوصيل.');
                abort_if($orders->contains(fn (Order $order) => ! $order->isGroupOrder()
                    || $order->discount_code_id !== $selected->discount_code_id
                    || $order->group_pricing_batch_id !== $selected->group_pricing_batch_id), 422,
                    'أكّد إرسال كل دفعة على حدة.');
                $shipment = app(GroupDispatch::class)->dispatch($selected, $request->input('shipment_confirmation'));

                return response()->json([
                    'success' => true,
                    'message' => 'تم ترحيل '.count($shipment['order_ids']).' طلب على نفس البوليصة.',
                ] + $shipment);
            }

            foreach ($orders as $order) {
                $failure = $this->withLockedIndividualShipment($order, function (Order $order) use ($status, $skipLogestechs, $user, $orderIds) {
                    // إذا الطلب عنده logestechs_order_id مسبقاً — تجاوز الـ API وحدّث مباشرة
                    if (! empty($order->logestechs_order_id)) {
                        $order->status       = $status;
                        $order->dispatched_at = now();
                        $order->save();
                        return null;
                    }

                    // 🚪 Admin bypass: تجاوز شركة التوصيل بالكامل
                    if ($skipLogestechs) {
                        $order->status       = $status;
                        $order->dispatched_at = now();
                        $order->save();
                        Log::info('LogesTechs Bypassed by admin', ['order_id' => $order->id, 'admin_id' => $user->id]);
                        return null;
                    }

                    // 1. Validation أولاً
                    if ($order->delivery_target === 'university') {
                        $institution = $order->diploma_id
                            ? \App\Models\Diploma::find($order->diploma_id)
                            : \App\Models\University::find($order->university_id);
                        if (! $institution?->city_id) {
                            $label = $order->diploma_id ? 'الكلية' : 'الجامعة';
                            return response()->json([
                                'success' => false,
                                'message' => "الطلب #{$order->id}: {$label} المحددة ليس لها موقع محدد، يرجى إضافة موقعها أولاً.",
                            ], 422);
                        }
                    } else {
                        if (! $order->governorate_id || ! $order->city_id || ! $order->area_id) {
                            return response()->json([
                                'success' => false,
                                'message' => "الطلب #{$order->id}: يرجى تحديث معلومات التوصيل (المحافظة، المدينة، المنطقة) أولاً.",
                            ], 422);
                        }
                    }

                    $logestechsResponse = $this->dispatchOrderToLogesTechs($order);

                    if (! $logestechsResponse['success']) {
                        return response()->json([
                            'success'          => false,
                            'message'          => "فشل ترحيل الطلب #{$order->id}: " . $logestechsResponse['message'],
                            'can_skip'         => $user->isAdmin(),  // 🔑 علّم الـ frontend إنه في bypass
                            'failed_order_ids' => $orderIds,
                        ], 422);
                    }

                    $order->logestechs_order_id = $logestechsResponse['data']['id'] ?? null;
                    $order->status              = $status;
                    $order->dispatched_at       = now();
                    $order->save();

                    return null;
                });
                if ($failure) return $failure;
            }

            return response()->json([
                'success' => true,
                'message' => 'تم ترحيل ' . $orders->count() . ' طلب بنجاح.',
            ]);
        }

        if ($status === Order::STATUS_COMPLETED) {
            $this->approveOrders($orderIds, $user);
        } elseif (in_array($status, Order::COMMISSION_EARNED_STATUSES, true)) {
            $ordersToComplete = Order::with('designer')->whereIn('id', $orderIds)->get();
            foreach ($ordersToComplete as $targetOrder) {
                $targetOrder->status = $status;
                $this->markDesignerDone($targetOrder);
                $targetOrder->save();
            }
        } else {
            \Illuminate\Support\Facades\DB::transaction(function () use ($orderIds, $updateData) {
                $codes = Order::whereIn('id', $orderIds)->pluck('discount_code_id')->filter()->unique();
                \App\Models\DiscountCode::whereIn('id', $codes)->orderBy('id')->lockForUpdate()->get();
                Order::whereIn('id', $orderIds)->get()->each(fn ($order) => $order->update($updateData));
            }, 3);
        }

        return response()->json([
            'success' => true,
            'message' => 'تم تحديث حالة ' . count($orderIds) . ' طلب بنجاح',
        ]);
    }

    /**
     * Deletes an order's related files, images, and notes — then soft-deletes the order.
     * Used by PurgeTestOrders command and legacy callers.
     */
    private function deleteOrderAndRelatedData(Order $order): void
    {
        $this->cleanupOrderRelatedData($order);
        $order->delete();
    }

    /**
     * Cleans up all files, images, and notes tied to an order without deleting the order row.
     * Called before both soft-delete (deleteOrderAndRelatedData) and forceDelete (forceDestroy).
     */
    private function cleanupOrderRelatedData(Order $order): void
    {
        // Collect all UserImage IDs referenced by this order
        $imageIdsToCheck = array_unique(array_filter(array_merge(
            array_filter([$order->front_image_id, $order->transparent_printing_id, $order->internal_image_id ?? null]),
            $this->decodeJsonIds($order->back_image_ids),
            $this->decodeJsonIds($order->additional_image_id),
            $this->decodeJsonIds($order->custom_design_image_id),
        )));

        if (! empty($imageIdsToCheck)) {
            UserImage::whereIn('id', $imageIdsToCheck)->get()->each(fn ($img) => $this->deleteUserImageFile($img));

            $usedByOthers = Order::where('id', '!=', $order->id)
                ->whereIn('front_image_id', $imageIdsToCheck)
                ->pluck('front_image_id')
                ->merge(
                    Order::where('id', '!=', $order->id)
                        ->whereIn('transparent_printing_id', $imageIdsToCheck)
                        ->pluck('transparent_printing_id')
                )
                ->unique()
                ->toArray();

            $safeToDelete = array_diff($imageIdsToCheck, $usedByOthers);
            if (! empty($safeToDelete)) {
                UserImage::whereIn('id', $safeToDelete)->delete();
            }
        }

        $designerSingleFields = ['designer_design_file', 'designer_decoration_file', 'designer_gift_file'];
        foreach ($designerSingleFields as $field) {
            $path = $order->$field;
            if ($path && Storage::disk('public')->exists($path)) {
                Storage::disk('public')->delete($path);
            }
        }

        $internalFiles = $order->designer_internal_files;
        if (is_string($internalFiles)) {
            $internalFiles = json_decode($internalFiles, true);
        }
        if (is_array($internalFiles)) {
            foreach ($internalFiles as $path) {
                if ($path && Storage::disk('public')->exists($path)) {
                    Storage::disk('public')->delete($path);
                }
            }
        }

        $order->notes()->delete();
    }

    private function decodeJsonIds(mixed $value): array
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }
        return is_array($value) ? $value : [];
    }

    /**
     * Delete physical image file from storage.
     */
    private function deleteUserImageFile(UserImage $userImage): void
    {
        if (! $userImage->image_path) {
            return;
        }

        $path = $userImage->image_path;

        // Skip external URLs
        if (Str::startsWith($path, ['http://', 'https://'])) {
            return;
        }

        // Handle different path formats
        $filePath = null;

        if (Str::startsWith($path, ['/storage/'])) {
            $relative = ltrim(str_replace('/storage/', '', $path), '/');
            $filePath = storage_path('app/public/' . $relative);
        } elseif (Str::startsWith($path, ['user_images/'])) {
            $filePath = storage_path('app/public/' . ltrim($path, '/'));
        } else {
            // Assume it's just a filename in user_images directory
            $filePath = storage_path('app/public/user_images/' . ltrim($path, '/'));
        }

        // Delete the file if it exists
        if ($filePath && file_exists($filePath)) {
            @unlink($filePath);
        }
    }

    public function addNote(Request $request)
    {
        $request->validate([
            'order_id' => 'required|exists:orders,id',
            'note' => 'required|string|max:1000',
        ]);

        $note = new Note;
        $note->order_id = $request->order_id;
        $note->user_id = auth()->id();
        $note->content = $request->note;

        if ($note->save()) {
            return response()->json([
                'success' => true,
                'note' => $this->commentData($note, 'd M Y h:i A'),
            ]);
        }

        return response()->json(['success' => false, 'message' => 'Failed to save note.'], 500);
    }

    public function getNotes($orderId)
    {
        $notes = Note::where('order_id', $orderId)
            ->when(! auth()->user()->canManageOrders(), fn ($notes) => $notes->where('content', '<>', ''))
            ->with('user:id,name')
            ->latest()
            ->get(['id', 'order_id', 'content', 'created_at', 'user_id']);

        return response()->json([
            'notes' => $notes->map(fn (Note $note) => $this->commentData($note, 'd M Y , h:i A')),
        ]);
    }

    private function commentData(Note $note, string $dateFormat): array
    {
        $data = [
            'id' => $note->id,
            'content' => $note->content,
            'created_at' => $note->created_at->format($dateFormat),
            'user_name' => $note->user?->name,
        ];
        if (auth()->user()->canManageOrders()) {
            $data['edit_url'] = route('orders.updateOrderComment', [$note->order_id, $note]);
            $data['version'] = hash('sha256', $note->content);
        }

        return $data;
    }

    public function updateOrderComment(Request $request, Order $order, int $note): JsonResponse
    {
        abort_unless($request->user()->canManageOrders(), 403);
        $data = $request->validate(['content' => 'present|nullable|string|max:1000', 'version' => 'required|string|size:64']);
        $content = $data['content'] ?? '';

        DB::transaction(function () use ($order, $note, $content, $data) {
            $currentOrder = Order::lockForUpdate()->findOrFail($order->id);
            $current = $currentOrder->notes()->lockForUpdate()->findOrFail($note);
            abort_unless(hash_equals(hash('sha256', $current->content), $data['version']), 409,
                'تغيّرت الملاحظة. حدّث الصفحة قبل الحفظ.');
            $current->update(['content' => $content]);
        }, 3);

        return response()->json(['content' => $content, 'version' => hash('sha256', $content)]);
    }

    public function downloadAllBackImages($orderId)
    {
        $order = Order::findOrFail($orderId);

        // 🟢 1) نجيب الصور من الـ Accessor (getBackImagesAttribute)
        $backImages = $order->back_images; // Collection من UserImage

        if ($backImages->isEmpty()) {
            return back()->with('error', 'لا توجد صور خلفية متاحة لهذا الطلب.');
        }

        // 🟢 2) تحضير مسار ملف الـ ZIP داخل storage/app
        $zipFileName = 'back_images_' . $orderId . '.zip';
        $zipFilePath = storage_path('app/' . $zipFileName);

        $zipDir = dirname($zipFilePath);
        if (! is_dir($zipDir)) {
            mkdir($zipDir, 0755, true);
        }

        if (file_exists($zipFilePath)) {
            @unlink($zipFilePath);
        }

        $zip = new \ZipArchive;

        $openResult = $zip->open($zipFilePath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        if ($openResult !== true) {
            Log::error('Zip open failed', [
                'result' => $openResult,
                'path' => $zipFilePath,
            ]);

            return back()->with('error', 'فشل إنشاء ملف ZIP (ZipArchive open).');
        }

        $tempFiles = [];

        foreach ($backImages as $img) {
            $path = $img->image_path;

            // 🔹 1) لو الصورة URL كامل
            if (Str::startsWith($path, ['http://', 'https://'])) {

                $imageContent = @file_get_contents($path);
                if ($imageContent === false) {
                    Log::warning('Failed to read image from URL', ['url' => $path]);

                    continue;
                }

                $fileName = basename(parse_url($path, PHP_URL_PATH)) ?: ('image_' . $img->id . '.jpg');

                $tmpDir = storage_path('app/tmp');
                if (! is_dir($tmpDir)) {
                    mkdir($tmpDir, 0755, true);
                }

                $tempPath = $tmpDir . '/' . uniqid('img_', true) . '_' . $fileName;

                file_put_contents($tempPath, $imageContent);

                $zip->addFile($tempPath, $fileName);
                $tempFiles[] = $tempPath;
            }

            // 🔹 2) لو مسار محلي
            else {

                $originalPath = $path;

                if (Str::startsWith($path, ['/storage/'])) {
                    $relative = ltrim(str_replace('/storage/', '', $path), '/');
                    $localPath = storage_path('app/public/' . $relative);
                } else {
                    // فقط اسم ملف → نضيف له user_images/
                    if (! Str::contains($path, '/')) {
                        $path = 'user_images/' . ltrim($path, '/');
                    }

                    $localPath = storage_path('app/public/' . ltrim($path, '/'));
                }

                if (! file_exists($localPath)) {
                    Log::warning('Local image not found for ZIP', [
                        'db_path' => $originalPath,
                        'final_path' => $path,
                        'local_path' => $localPath,
                    ]);

                    continue;
                }

                $zip->addFile($localPath, basename($localPath));
            }
        }

        $closeResult = $zip->close();

        if ($closeResult === false) {
            Log::error('Zip close failed', ['path' => $zipFilePath]);

            return back()->with('error', 'فشل إغلاق ملف ZIP.');
        }

        if (! file_exists($zipFilePath)) {
            Log::error('ZIP file not found after close()', ['path' => $zipFilePath]);

            return back()->with('error', 'لم يتم إنشاء ملف ZIP بنجاح.');
        }

        return response()->download($zipFilePath)->deleteFileAfterSend(true);
    }

    /**
     * Export filtered orders as CSV.
     */
    public function exportExcel(Request $request)
    {
        $productFilter = $request->validate(['book_type_id' => self::PRODUCT_FILTER_RULES]);
        $filters = [
            'status' => $request->get('status'),
            'book_type_id' => $productFilter['book_type_id'] ?? null,
            'additives' => $request->get('additives'),
            'search' => $request->get('search'),
            'date_from' => $request->get('date_from'),
            'date_to' => $request->get('date_to'),
        ];

        $fileName = 'orders-' . now()->format('Y-m-d_H-i-s') . '.csv';

        return Excel::download(
            new OrdersExport($filters),
            $fileName,
            ExcelFormat::CSV,
            [
                'Content-Type' => 'text/csv; charset=UTF-8',
            ]
        );
    }

    public function downloadAllAdditionalImages($orderId)
    {
        // نجيب الطلب
        $order = Order::findOrFail($orderId);

        // نجيب الصور الإضافية من الـ JSON الموجود في additional_image_id
        $images = $order->additionalImagesFromIds(); // Collection من UserImage

        if ($images->isEmpty()) {
            return back()->with('error', 'لا توجد صور إضافية لهذا الطلب.');
        }

        $zip = new \ZipArchive;
        $zipFileName = 'additional_images_' . $orderId . '.zip';
        $zipFilePath = storage_path('app/public/' . $zipFileName);

        // نتأكد من وجود فولدر storage/app/public
        $zipDir = dirname($zipFilePath);
        if (! is_dir($zipDir)) {
            mkdir($zipDir, 0755, true);
        }

        // لو في ملف قديم بنفس الاسم نحذفه
        if (file_exists($zipFilePath)) {
            @unlink($zipFilePath);
        }

        if ($zip->open($zipFilePath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true) {

            foreach ($images as $img) {
                if (! $img->image_path) {
                    continue;
                }

                $path = $img->image_path;

                // 🔹 لو الصورة URL خارجي
                if (Str::startsWith($path, ['http://', 'https://'])) {
                    try {
                        $contents = @file_get_contents($path);
                        if ($contents === false) {
                            continue;
                        }

                        $fileName = basename(parse_url($path, PHP_URL_PATH)) ?: ('image_' . $img->id . '.jpg');
                        $tempPath = storage_path('app/tmp_' . $fileName);

                        // نخزنها مؤقتًا
                        file_put_contents($tempPath, $contents);

                        // نضيفها للـ ZIP
                        $zip->addFile($tempPath, $fileName);
                    } catch (\Throwable $e) {
                        continue;
                    }
                }
                // 🔹 صورة مرفوعة ومحفوظة في storage/user_images
                else {
                    // نفس المنطق اللي مستخدمه في backImages
                    if (Str::startsWith($path, ['/storage/'])) {
                        $relative = ltrim(str_replace('/storage/', '', $path), '/');
                        $localPath = storage_path('app/public/' . $relative);
                    } elseif (Str::startsWith($path, ['user_images/'])) {
                        $localPath = storage_path('app/public/' . ltrim($path, '/'));
                    } else {
                        // اعتبره اسم ملف عادي داخل user_images
                        $localPath = storage_path('app/public/user_images/' . ltrim($path, '/'));
                    }

                    if (file_exists($localPath)) {
                        $zip->addFile($localPath, basename($localPath));
                    }
                }
            }

            $zip->close();

            return response()->download($zipFilePath)->deleteFileAfterSend(true);
        }

        return back()->with('error', 'Failed to create ZIP file.');
    }

    public function updateDesigner(Request $request)
    {
        $request->validate([
            'order_id' => 'required|exists:orders,id',
            'designer_id' => 'nullable|exists:users,id',
        ]);

        $order = Order::findOrFail($request->order_id);
        $user = $request->user();

        if ($user->isDesigner() && ! $user->canManageOrders() && $user->isPenalized()) {
            // Prevent them from taking new orders
            if ($request->designer_id == $user->id && $order->designer_id != $user->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'عذراً، لقد تجاوزت الحد الأقصى للتعديلات المسموحة أو تم إيقافك مؤقتاً. لا يمكنك استلام طلبات جديدة.',
                ], 403);
            }
        }

        if (! $user->canManageOrders()) {

            // لازم يكون Designer أصلاً
            if (! $user->isDesigner()) {
                return response()->json([
                    'success' => false,
                    'message' => 'غير مصرح لك بتعديل المصمم.',
                ], 403);
            }

            // الطلب معيّن على مصمم آخر → ممنوع يلمسه
            if ($order->designer_id && $order->designer_id !== $user->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'هذا الطلب معيّن لمصمم آخر.',
                ], 403);
            }

            // المصمم العادي يسمح له فقط بتعيين نفسه على الطلب أو إزالة تعيينه لنفسه (إرجاعه لـ غير معيّن)
            if ($request->filled('designer_id') && (int) $request->designer_id !== (int) $user->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'يمكنك فقط تعيين نفسك كمصمم لهذا الطلب.',
                ], 403);
            }
        }

        // 📝 حفظ الـ designer_id (Admin / Supervisor يقدر يعيّن مصمم أو مشرف أو يفرّغ)
        $previousDesignerId = $order->designer_id;
        $order->designer_id = $request->designer_id ?: null;

        if ((int) $previousDesignerId !== (int) $order->designer_id) {
            $order->unsetRelation('designer');
            if (! $order->designer_id) {
                $order->designer_commission = null;
            } elseif (in_array($order->status, Order::COMMISSION_EARNED_STATUSES, true)) {
                $order->designer_commission = $order->calculateCommissionAmount();
            }
        }

        $order->save();

        return response()->json([
            'success' => true,
            'message' => 'تم تحديث المصمم بنجاح.',
        ]);
    }

    public function updateBinding(Request $request, $id)
    {
        /** @var \App\Models\User $user */
        $user = $request->user();
        $order = Order::with('bookDecoration')->findOrFail($id);

        if (! $user->canEditOrderDetails()) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'غير مصرح لك بتعديل تجليد الدفتر.',
                ], 403);
            }

            abort(403, 'غير مصرح لك بتعديل تجليد الدفتر.');
        }

        // ✅ فاليديشين
        $validated = $request->validate([
            'is_with_additives' => ['nullable'], // checkbox
            'is_sponge' => ['nullable'], // checkbox
            'gift_title' => ['nullable', 'string', 'max:1000'],
            'internal_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:20480'],
            'transparent_printing_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:20480'],

            // ⬅️ حقل النص الجديد لاسم الزخرفة
            'book_decoration_name' => ['nullable', 'string', 'max:255'],
            'binding_followup_note' => ['nullable', 'string', 'max:5000'],
        ]);

        // 🧽 إسفنج
        $order->is_sponge = $request->boolean('is_sponge');

        // 📝 تعديل نص الزخرفة (تعديل الـ BookDecoration نفسه)
        if ($request->filled('book_decoration_name') && $order->bookDecoration) {
            $order->bookDecoration->name = $request->input('book_decoration_name');
            $order->bookDecoration->save();
        }

        // 🖼️ رفع / تغيير الصورة الداخلية
        if ($request->hasFile('internal_image')) {
            $file = $request->file('internal_image');

            $timestamp = time();
            $original = $file->getClientOriginalName();
            $imageName = $timestamp . '_' . $original;

            $file->storeAs('user_images', $imageName, 'public');

            $userImage = UserImage::create([
                'image_path' => $imageName,
            ]);

            $order->internal_image_id = $userImage->id;
        }

        // 🖼️ رفع / تغيير صورة الطباعة الشفافة
        if ($request->hasFile('transparent_printing_image')) {
            $file = $request->file('transparent_printing_image');

            $timestamp = time();
            $original = $file->getClientOriginalName();
            $imageName = $timestamp . '_' . $original;

            $file->storeAs('user_images', $imageName, 'public');

            $userImage = UserImage::create([
                'image_path' => $imageName,
            ]);

            $order->transparent_printing_id = $userImage->id;
        }

        DB::transaction(function () use ($order, $validated) {
            $order->save();
            $this->appendFollowupNote($order, 'binding_followup_note', $validated['binding_followup_note'] ?? null);
        }, 3);

        // ⚡ لو الطلب جاينا بـ AJAX → نرجّع JSON ونترك الصفحة زي ما هي
        if ($request->ajax() || $request->wantsJson()) {

            $html = '';
            if ($order->binding_followup_note) {
                // نرجع الـ HTML الجاهز عشان نحطه جوه البوكس
                $html = nl2br(e($order->binding_followup_note));
            } else {
                $html = '<span class="text-muted">لا توجد ملاحظات حتى الآن.</span>';
            }

            return response()->json([
                'success' => true,
                'message' => 'تم حفظ ملاحظات التجليد بنجاح.',
                'html' => $html,
            ]);
        }

        // 🚶‍♂️ طلب عادي (لو فتحتيه من مكان ثاني مثلاً)
        return redirect()
            ->route('orders.show', $order->id)
            ->with('success', 'تم تحديث تجليد الدفتر بنجاح.');
    }

    public function updateDeliveryFollowup(Request $request, $id)
    {
        /** @var \App\Models\User $user */
        $user = $request->user();

        if (! $user->canEditOrderDetails()) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'غير مصرح لك بتعديل ملاحظات التوصيل.',
                ], 403);
            }

            abort(403, 'غير مصرح لك بتعديل ملاحظات التوصيل.');
        }

        $request->validate([
            'delivery_followup_note' => ['nullable', 'string', 'max:5000'],
        ]);

        $order = Order::findOrFail($id);

        $this->appendFollowupNote($order, 'delivery_followup_note', $request->input('delivery_followup_note'));

        // 👇 لو الطلب من AJAX (fetch) نرجع JSON
        if ($request->expectsJson()) {
            $html = $order->delivery_followup_note
                ? nl2br(e($order->delivery_followup_note))
                : '<span class="text-muted">لا توجد ملاحظات حتى الآن.</span>';

            return response()->json([
                'success' => true,
                'html' => $html,
                'message' => 'تم حفظ ملاحظات المتابعة على التوصيل بنجاح.',
            ]);
        }

        // 👈 لو فورم عادي (بدون AJAX) نرجع back زي ما هو
        return back()->with('success', 'تم حفظ ملاحظات المتابعة على التوصيل بنجاح.');
    }

    public function updateDesignFollowup(Request $request, Order $order)
    {
        /** @var \App\Models\User $user */
        $user = $request->user();

        if (! $user->canEditOrderDetails()) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'غير مصرح لك بتعديل ملاحظات المتابعة على التصميم.',
                ], 403);
            }

            abort(403, 'غير مصرح لك بتعديل ملاحظات المتابعة على التصميم.');
        }

        // ✅ فاليديشين بسيط
        $data = $request->validate([
            'design_followup_note' => ['nullable', 'string', 'max:5000'],
        ]);

        $this->appendFollowupNote($order, 'design_followup_note', $data['design_followup_note'] ?? null);

        if ($request->expectsJson()) {
            $html = $order->design_followup_note
                ? nl2br(e($order->design_followup_note))
                : '<span class="text-muted">لا توجد ملاحظات متابعة حتى الآن.</span>';

            return response()->json([
                'success' => true,
                'html' => $html,
                'message' => 'تم حفظ ملاحظات المتابعة على التصميم بنجاح.',
            ]);
        }

        return back()->with('success', 'تم حفظ ملاحظات المتابعة على التصميم بنجاح.');
    }

    /**
     * تحويل مسار الصورة إلى URL جاهز للعرض في الـ Blade.
     */
    private function resolveImageUrl(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        if (Str::startsWith($path, ['http://', 'https://'])) {
            return $path;
        }

        if (Str::startsWith($path, ['user_images/'])) {
            return asset('storage/' . ltrim($path, '/'));
        }

        if (Str::startsWith($path, ['/storage/'])) {
            return asset(ltrim($path, '/'));
        }

        // افتراضياً نخزنه في storage/user_images
        return asset('storage/user_images/' . ltrim($path, '/'));
    }

    /**
     * جلب كود الـ SVG الخاص بالاسم العربي (أول اسم) إن وجد.
     */
    private function resolveNameSvg(?string $usernameAr, $orderId): ?array
    {
        if (! $usernameAr) {
            return null;
        }

        $firstArabicName = ArabicNameNormalizer::firstArabicName($usernameAr);
        if (! $firstArabicName) {
            return null;
        }

        $normalized = ArabicNameNormalizer::normalize($firstArabicName);

        $svgNameRow = SvgName::where('normalized_name', $normalized)->first();

        if ($svgNameRow && ! empty($svgNameRow->svg_code)) {

            // 1. إنشاء مجلد مؤقت للـ SVGs
            $svgDir = storage_path('app/public/temp_svgs');
            if (! is_dir($svgDir)) {
                mkdir($svgDir, 0755, true);
            }

            // 2. اسم ملف فريد (بدون استخدام ?v= في الرابط لأن الفوتوشوب يكرهها)
            $fileName = 'name_' . $orderId . '_' . uniqid() . '.svg';
            $filePath = $svgDir . '/' . $fileName;

            // 3. تنظيف وتجهيز كود الـ SVG
            $svgCode = trim($svgNameRow->svg_code);

            // إزالة أي ترويسة XML قديمة لتجنب التكرار
            $svgCode = preg_replace('/<\?xml.*?\?>/is', '', $svgCode);

            // إذا لم يكن يحتوي على <svg> أصلاً (عبارة عن مسارات فقط)
            if (! preg_match('/<svg/i', $svgCode)) {
                $svgCode = '<svg xmlns="http://www.w3.org/2000/svg" version="1.1" viewBox="0 0 1000 1000" width="1000" height="1000">' . "\n" . $svgCode . "\n" . '</svg>';
            } else {
                // التأكد من وجود xmlns والأبعاد الثابتة
                if (! preg_match('/xmlns=/i', $svgCode)) {
                    $svgCode = preg_replace('/<svg/i', '<svg xmlns="http://www.w3.org/2000/svg" version="1.1"', $svgCode, 1);
                }
                $svgCode = preg_replace('/width\s*=\s*["\']?[0-9.]+%\s*["\']?/i', 'width="1000"', $svgCode);
                $svgCode = preg_replace('/height\s*=\s*["\']?[0-9.]+%\s*["\']?/i', 'height="1000"', $svgCode);
            }

            // إضافة الترويسة الرسمية كأول سطر
            $svgCode = '<?xml version="1.0" encoding="utf-8"?>' . "\n" . trim($svgCode);

            // 4. الحفظ والإرجاع
            file_put_contents($filePath, $svgCode);

            return [
                'code' => $svgCode,
                'url' => asset('storage/temp_svgs/' . $fileName), // 👈 رابط نظيف 100% بدون استعلامات
            ];
        }

        return null;
    }

    /**
     * تجهيز صورة التصميم المختار (bookDesign) + العنوان المناسب.
     *
     * @return array{0: string|null, 1: string|null} [imageUrl, title]
     */
    private function resolveDesignImage(Order $order): array
    {
        $designImagePath = null;
        $designTitle = null;

        if ($order->bookDesign) {
            $designTitle = $order->bookDesign->title
                ?? $order->bookDesign->name_ar
                ?? $order->bookDesign->name
                ?? null;

            if ($order->bookDesign->image) {
                $path = $order->bookDesign->image;

                if (Str::startsWith($path, ['http://', 'https://'])) {
                    $designImagePath = $path;
                } else {
                    // حسب شغلك القديم كنت تستخدم asset مباشرة
                    $designImagePath = asset($path);
                }
            }
        }

        return [$designImagePath, $designTitle];
    }

    public function updateNotebookFollowup(Request $request, Order $order)
    {
        $user = $request->user();

        if (! $user->canEditOrderDetails()) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'غير مصرح لك بتعديل ملاحظات الدفتر.',
                ], 403);
            }

            abort(403, 'غير مصرح لك بتعديل ملاحظات الدفتر.');
        }

        $data = $request->validate([
            'notebook_followup_note' => ['nullable', 'string', 'max:5000'],
        ]);

        $this->appendFollowupNote($order, 'notebook_followup_note', $data['notebook_followup_note'] ?? null);

        if ($request->expectsJson()) {
            $html = $order->notebook_followup_note
                ? nl2br(e($order->notebook_followup_note))
                : '<span class="text-muted">لا توجد ملاحظات دفتر حتى الآن.</span>';

            return response()->json([
                'success' => true,
                'html' => $html,
                'message' => 'تم حفظ ملاحظات الدفتر بنجاح.',
            ]);
        }

        return back()->with('success', 'تم حفظ ملاحظات الدفتر بنجاح.');
    }

    private function appendFollowupNote(Order $order, string $field, ?string $content): void
    {
        if (blank($content)) return;

        DB::transaction(function () use ($order, $field, $content) {
            $current = Order::lockForUpdate()->findOrFail($order->id);
            $entry = '--- '.now()->format('Y-m-d h:i A')." ---\n".$content;
            $note = filled($current->{$field}) ? $current->{$field}."\n\n".$entry : $entry;
            $values = [$field => $note];
            if ($field !== 'delivery_followup_note') $values['designer_read_notes'] = false;
            Order::whereKey($current->id)->update($values);
            $order->{$field} = $note;
        }, 3);
    }

    public function previewOrderDiscountChange(Request $request, Order $order, OrderDiscountChange $discountChange)
    {
        abort_unless($request->user()->canEditOrderDetails(), 403);
        $validated = $request->validate([
            'discount_code_id' => 'present|nullable|integer|exists:discount_codes,id',
            'original_discount_code_id' => 'nullable|integer',
        ]);

        return response()->json($discountChange->update($order, $validated, preview: true));
    }

    public function updateOrderCoreData(Request $request, Order $order, OrderDiscountChange $discountChange)
    {
        $user = $request->user();
        if (! $user->canEditOrderDetails()) {
            abort(403, 'غير مصرح لك بتعديل بيانات الطلب.');
        }

        $validated = $request->validate([
            'book_type_id' => 'nullable|exists:book_types,id',
            'book_color_id' => 'nullable|exists:book_type_colors,id',
            'user_gender' => 'nullable|in:male,female',
            'final_price' => 'nullable|numeric',
            'final_price_with_discount' => 'nullable|numeric',
            'discount_code_id' => 'nullable|integer|exists:discount_codes,id',
            'original_discount_code_id' => 'nullable|integer',
            'discount_confirmation' => 'nullable|string|size:64',
            'is_with_additives' => 'nullable',
        ]);

        // Handle checkbox — not sent when unchecked
        $validated['is_with_additives'] = $request->boolean('is_with_additives');

        $discountChange->update($order, $validated);

        $message = 'تم تحديث تفاصيل الطلب بنجاح.';
        if ($request->expectsJson()) {
            $request->session()->flash('success', $message);

            return response()->json(['message' => $message]);
        }

        return back()->with('success', $message);
    }

    public function updateGraduateInfo(Request $request, Order $order)
    {
        $user = $request->user();
        if (! $user->canEditOrderDetails()) {
            abort(403, 'غير مصرح لك بتعديل بيانات الخريج.');
        }

        $validated = $request->validate([
            'username_ar' => 'required|string|max:255',
            'username_en' => 'nullable|string|max:255',
            'user_phone_number' => 'nullable|string|max:50',
            'university_id' => 'nullable|exists:universities,id',
            'university_major_id' => 'nullable|exists:majors,id',
            'diploma_id' => 'nullable|exists:diplomas,id',
            'diploma_major_id' => 'nullable|exists:diploma_majors,id',
            'note' => 'prohibited',
            'front_image' => 'nullable|image|mimes:jpg,jpeg,png,webp,gif|max:20480',
            'back_images' => 'nullable|array',
            'back_images.*' => 'image|mimes:jpg,jpeg,png,webp,gif|max:20480',
            'custom_design_images' => 'nullable|array',
            'custom_design_images.*' => 'image|mimes:jpg,jpeg,png,webp,gif|max:20480',
            'new_svg' => 'nullable|file|mimes:svg,txt|max:512',
        ]);

        // Update university / diploma IDs only (school_name & major_name columns are DROPPED)
        if ($request->filled('university_id')) {
            $order->university_id = $request->university_id;
            // Clear diploma fields if university is selected
            $order->diploma_id = null;
            $order->diploma_major_id = null;

            if ($request->filled('university_major_id')) {
                $order->university_major_id = $request->university_major_id;
            }
        } elseif ($request->filled('diploma_id')) {
            $order->diploma_id = $request->diploma_id;
            // Clear university fields if diploma is selected
            $order->university_id = null;
            $order->university_major_id = null;

            if ($request->filled('diploma_major_id')) {
                $order->diploma_major_id = $request->diploma_major_id;
            }
        }

        if (array_key_exists('username_ar', $validated)) {
            $order->username_ar = $validated['username_ar'];
        }
        if (array_key_exists('username_en', $validated)) {
            $order->username_en = $validated['username_en'];
        }
        if (array_key_exists('user_phone_number', $validated)) {
            $order->user_phone_number = $validated['user_phone_number'];
        }

        // 🖼️ Front Image upload
        if ($request->hasFile('front_image')) {
            $file = $request->file('front_image');
            $imageName = time() . '_' . $file->getClientOriginalName();
            $file->storeAs('user_images', $imageName, 'public');
            $userImage = UserImage::create(['image_path' => $imageName]);
            $order->front_image_id = $userImage->id;
        }

        // 🖼️ Back Images upload (overwrite)
        if ($request->hasFile('back_images')) {
            $backIds = [];
            foreach ($request->file('back_images') as $file) {
                $imageName = time() . '_' . $file->getClientOriginalName();
                $file->storeAs('user_images', $imageName, 'public');
                $userImage = UserImage::create(['image_path' => $imageName]);
                $backIds[] = $userImage->id;
            }
            // Merge with existing
            $existingIds = $order->back_image_ids;
            if (is_string($existingIds)) {
                $decoded = json_decode($existingIds, true);
                if (json_last_error() === JSON_ERROR_NONE) {
                    $existingIds = $decoded;
                }
            }
            if (! is_array($existingIds)) {
                $existingIds = ! empty($existingIds) ? [(int) $existingIds] : [];
            }
            $order->back_image_ids = array_values(array_unique(array_merge($existingIds, $backIds)));
        }

        // 🖼️ Custom Design Images upload (إضافة الصور الجديدة إلى جانب الحالية)
        if ($request->hasFile('custom_design_images')) {
            $customIds = [];
            foreach ($request->file('custom_design_images') as $file) {
                $imageName = time() . '_' . uniqid() . '_' . $file->getClientOriginalName();
                $file->storeAs('user_images', $imageName, 'public');
                $userImage = UserImage::create(['image_path' => $imageName]);
                $customIds[] = $userImage->id;
            }
            $existingIds = $order->custom_design_image_id;
            if (is_string($existingIds)) {
                $decoded = json_decode($existingIds, true);
                if (json_last_error() === JSON_ERROR_NONE) {
                    $existingIds = $decoded;
                }
            }
            if (! is_array($existingIds)) {
                $existingIds = ! empty($existingIds) ? [(int) $existingIds] : [];
            }
            $order->custom_design_image_id = array_values(array_unique(array_merge($existingIds, $customIds)));
        }

        // SVG Upload
        if ($request->hasFile('new_svg')) {
            $content = file_get_contents($request->file('new_svg')->getRealPath());
            if ($order->svg) {
                $order->svg->update(['svg_code' => $content]);
            } else {
                $svg = \App\Models\Svg::create(['svg_code' => $content, 'title' => 'Uploaded via Graduate Modal']);
                $order->svg_id = $svg->id;
            }
        }

        $order->save();

        return back()->with('success', 'تم تحديث معلومات الخريج بنجاح.');
    }

    public function updateOrderNote(Request $request, Order $order, string $field = 'decoration_note'): JsonResponse
    {
        abort_unless($request->user()->canManageOrders(), 403);
        abort_unless(in_array($field, self::ORDER_NOTE_FIELDS, true), 404);
        $data = $request->validate([
            $field => $field === 'decoration_note' ? 'present|nullable|string|max:255' : 'present|nullable|string',
            'version' => 'required|string|size:64',
        ]);
        $note = $data[$field];
        if ($field === 'notebook_followup_note' && strlen($note ?? '') > 65535) {
            throw \Illuminate\Validation\ValidationException::withMessages([$field => 'نص ملاحظات الدفتر أطول من الحد المسموح.']);
        }

        DB::transaction(function () use ($order, $data, $note, $field) {
            $current = Order::lockForUpdate()->findOrFail($order->id);
            abort_unless(hash_equals(hash('sha256', (string) $current->{$field}), $data['version']), 409,
                'تغيّرت الملاحظة. حدّث الصفحة قبل الحفظ.');

            if ($current->{$field} !== $note) {
                $values = [$field => $note];
                if ($note !== null && in_array($field, ['design_followup_note', 'notebook_followup_note', 'binding_followup_note'], true)) {
                    $values['designer_read_notes'] = false;
                }
                Order::whereKey($current->id)->update($values);
            }
        }, 3);

        return response()->json([$field => $note, 'version' => hash('sha256', (string) $note)]);
    }

    public function updateInternalBook(Request $request, Order $order)
    {
        $user = $request->user();
        if (! $user->canEditOrderDetails()) {
            abort(403, 'غير مصرح لك بتعديل الدفتر من الداخل.');
        }

        $validated = $request->validate([
            'gift_type' => 'nullable|string',
            'gift_title' => 'nullable|string',
            'notebook_followup_note' => 'prohibited',
            'internal_images.*' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:10240',
            'transparent_image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:10240',
            'decoration_image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:10240',
        ]);

        $order->fill([
            'gift_type' => $validated['gift_type'] ?? $order->gift_type,
            'gift_title' => $validated['gift_title'] ?? $order->gift_title,
        ]);

        if ($request->hasFile('transparent_image')) {
            $path = $request->file('transparent_image')->store('user_images', 'public');
            $userImage = \App\Models\UserImage::create(['image_path' => $path]);
            $order->transparent_printing_id = $userImage->id;
        }

        if ($request->hasFile('internal_images')) {
            $existingIds = $order->additional_image_id;
            if (is_string($existingIds)) {
                $existingIds = json_decode($existingIds, true);
            }
            if (! is_array($existingIds)) {
                $existingIds = [];
            }

            $newIds = [];
            foreach ($request->file('internal_images') as $file) {
                $path = $file->store('user_images', 'public');
                $userImage = \App\Models\UserImage::create(['image_path' => $path]);
                $newIds[] = $userImage->id;
            }

            $order->additional_image_id = array_merge($existingIds, $newIds);
        }

        if ($request->hasFile('decoration_image')) {
            $path = $request->file('decoration_image')->store('user_images', 'public');
            $decoration = \App\Models\BookDecoration::create([
                'name' => '',
                'image' => asset('storage/' . $path),
            ]);
            $order->book_decorations_id = $decoration->id;
        }

        $order->designer_commission = $this->calculateDesignerCommission($order);
        $order->save();

        return back()->with('success', 'تم تحديث الدفتر من الداخل بنجاح.');
    }

    public function updateBindingTab(Request $request, Order $order)
    {
        $user = $request->user();
        if (! $user->canEditOrderDetails()) {
            abort(403, 'غير مصرح لك بتعديل التجليد.');
        }

        $validated = $request->validate([
            'book_decorations_id' => 'nullable|exists:book_decorations,id',
            'pages_number' => 'nullable|integer',
            'is_sponge' => 'nullable|boolean',
            'new_svg' => 'nullable|file|mimes:svg,txt|max:512',
            'designer_design_file' => 'nullable|array',
            'designer_design_file.*' => 'nullable|file|max:102400',
            'designer_decoration_file' => 'nullable|array',
            'designer_decoration_file.*' => 'nullable|file|max:102400',
            'designer_internal_files' => 'nullable|array',
            'designer_internal_files.*' => 'nullable|file|max:102400',
            'designer_gift_file' => 'nullable|array',
            'designer_gift_file.*' => 'nullable|file|max:102400',
        ]);

        if (array_key_exists('book_decorations_id', $validated)) {
            $order->book_decorations_id = $validated['book_decorations_id'];
        }
        if (array_key_exists('pages_number', $validated)) {
            $order->pages_number = $validated['pages_number'];
        }
        $order->is_sponge = $request->boolean('is_sponge');

        if ($request->hasFile('new_svg')) {
            $content = file_get_contents($request->file('new_svg')->getRealPath());
            if ($order->svg) {
                $order->svg->update(['svg_code' => $content]);
            } else {
                $svg = \App\Models\Svg::create(['svg_code' => $content, 'title' => 'Uploaded via Modal']);
                $order->svg_id = $svg->id;
            }
        }

        if ($request->hasFile('designer_design_file')) {
            $files = $request->file('designer_design_file');
            $file = is_array($files) ? $files[0] : $files;
            $order->designer_design_file = $file->store('designer_uploads', 'public');
        }
        if ($request->hasFile('designer_decoration_file')) {
            $files = $request->file('designer_decoration_file');
            $file = is_array($files) ? $files[0] : $files;
            $order->designer_decoration_file = $file->store('designer_uploads', 'public');
        }
        if ($request->hasFile('designer_gift_file')) {
            $files = $request->file('designer_gift_file');
            $file = is_array($files) ? $files[0] : $files;
            $order->designer_gift_file = $file->store('designer_uploads', 'public');
        }
        if ($request->hasFile('designer_internal_files')) {
            $existing = is_array($order->designer_internal_files) ? $order->designer_internal_files : [];
            $newPaths = [];
            foreach ($request->file('designer_internal_files') as $file) {
                $newPaths[] = $file->store('designer_uploads', 'public');
            }
            $order->designer_internal_files = array_merge($existing, $newPaths);
        }

        $order->designer_commission = $this->calculateDesignerCommission($order);
        $order->save();

        return back()->with('success', 'تم تحديث معلومات التجليد وحفظ ملفات المصمم بنجاح.');
    }

    public function updateDeliveryInfo(Request $request, Order $order)
    {
        $isHome = $request->input('delivery_target') === 'home';

      $request->validate([
    'delivery_target'        => 'required|in:home,university',
    'delivery_number_one'    => 'required|string|max:20',
    'delivery_number_two'    => 'nullable|string|max:20',
    'governorate_id'         => 'nullable|exists:governorates,id',
    'city_id'                => 'nullable|exists:cities,id',
    'area_id'                => 'nullable|exists:areas,id',
    'address'                => 'nullable|string|max:1000',
    'delivery_university_id' => 'nullable|exists:universities,id',
]);

        $order->update([
            'delivery_target'        => $request->delivery_target,
            'delivery_number_one'    => $request->delivery_number_one,
            'delivery_number_two'    => $request->delivery_number_two,
            'governorate_id'         => $isHome ? $request->governorate_id : null,
            'city_id'                => $isHome ? $request->city_id        : null,
            'area_id'                => $isHome ? $request->area_id        : null,
            'address'                => $request->address,
            'delivery_university_id' => !$isHome ? $request->delivery_university_id : null,
        ]);

        return back()->with('success', 'تم تحديث معلومات التوصيل بنجاح.');
    }

    public function adminGetCities($governorateId)
    {
        return response()->json(
            \App\Models\City::where('governorate_id', $governorateId)
                ->get(['id', 'name_ar', 'name_en'])
        );
    }

    public function adminGetAreas($cityId)
    {
        return response()->json(
            \App\Models\Area::where('city_id', $cityId)
                ->get(['id', 'name_ar', 'name_en'])
        );
    }
    public function deleteImage(Request $request, $id)
    {
        $user = $request->user();
        $order = Order::findOrFail($id);

        if (! $user->canEditOrderDetails()) {
            return response()->json(['success' => false, 'message' => 'غير مصرح لك بحذف الصور.'], 403);
        }

        $request->validate([
            'field_name' => 'required|string',
            'image_id' => 'nullable|integer',
            'file_path' => 'nullable|string',
        ]);

        $fieldName = $request->field_name;
        $imageId = $request->image_id;
        $filePath = $request->file_path;

        try {
            // 1. صور مفردة (العلاقة مع UserImage)
            if (in_array($fieldName, ['front_image_id', 'transparent_printing_id', 'internal_image_id'])) {
                $imgIdToDelete = $order->$fieldName;
                $order->$fieldName = null;
                $order->save();

                if ($imgIdToDelete) {
                    $userImg = UserImage::find($imgIdToDelete);
                    if ($userImg) {
                        $this->deleteUserImageFile($userImg);
                    }
                    UserImage::where('id', $imgIdToDelete)->delete();
                }
            }
            // 2. صورة الزخرفة (العلاقة مع BookDecoration)
            elseif ($fieldName === 'book_decorations_id') {
                $decIdToDelete = $order->$fieldName;
                $order->$fieldName = null;
                $order->save();

                if ($decIdToDelete) {
                    BookDecoration::where('id', $decIdToDelete)->delete();
                }
            }
            // 3. مصفوفات الصور (JSON Arrays of UserImage IDs)
            elseif (in_array($fieldName, ['back_image_ids', 'additional_image_id', 'custom_design_image_id'])) {
                if (! $imageId) {
                    throw new \Exception('Image ID required');
                }

                $ids = $order->$fieldName;
                if (is_string($ids)) {
                    $ids = json_decode($ids, true);
                }
                if (! is_array($ids)) {
                    $ids = [];
                }

                // تصفية المصفوفة وحذف الـ ID
                $ids = array_values(array_filter($ids, function ($id) use ($imageId) {
                    return $id != $imageId;
                }));

                $order->$fieldName = json_encode($ids);
                $order->save();

                $userImg = UserImage::find($imageId);
                if ($userImg) {
                    $this->deleteUserImageFile($userImg);
                }
                UserImage::where('id', $imageId)->delete();
            }
            // 4. صور المصمم المفردة (مخزنة كمسار مباشر)
            elseif (in_array($fieldName, ['designer_design_file', 'designer_decoration_file', 'designer_gift_file'])) {
                $pathToDelete = $order->$fieldName;
                $order->$fieldName = null;
                $order->save();

                if ($pathToDelete && \Storage::disk('public')->exists($pathToDelete)) {
                    \Storage::disk('public')->delete($pathToDelete);
                }
            }
            // 5. صور المصمم الداخلية (مصفوفة مسارات مباشرة)
            elseif ($fieldName === 'designer_internal_files') {
                if (! $filePath) {
                    throw new \Exception('File path required');
                }

                $paths = $order->$fieldName;
                if (is_string($paths)) {
                    $paths = json_decode($paths, true);
                }
                if (! is_array($paths)) {
                    $paths = [];
                }

                $paths = array_values(array_filter($paths, function ($p) use ($filePath) {
                    return $p !== $filePath;
                }));

                $order->$fieldName = $paths;
                $order->save();

                if (\Storage::disk('public')->exists($filePath)) {
                    \Storage::disk('public')->delete($filePath);
                }
            } else {
                throw new \Exception('Invalid field name');
            }

            return response()->json(['success' => true, 'message' => 'تم حذف الصورة بنجاح.']);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'حدث خطأ: ' . $e->getMessage()], 500);
        }
    }

    public function updateDesignImage(Request $request, Order $order)
    {
        $user = $request->user();
        if (! $user->canEditOrderDetails()) {
            abort(403, 'غير مصرح لك بتعديل التصميم.');
        }

        $request->validate([
            'design_image' => 'required|image|mimes:jpg,jpeg,png,webp|max:10240',
        ]);

        if ($request->hasFile('design_image')) {
            $path = $request->file('design_image')->store('user_images', 'public');

            // Create a new BookDesign for this order
            $design = \App\Models\BookDesign::create([
                'image' => asset('storage/' . $path),
                'is_uploaded_by_user' => false,
            ]);

            $order->book_design_id = $design->id;
            $order->save();
        }

        return back()->with('success', 'تم تعديل صورة التصميم المختارة بنجاح.');
    }

    public function updateCustomDesignImage(Request $request, Order $order)
    {
        $user = $request->user();
        if (! $user->canEditOrderDetails()) {
            abort(403, 'غير مصرح لك بتعديل صور تصميم آخر.');
        }

        $request->validate([
            'custom_design_file' => 'required|image|mimes:jpg,jpeg,png,webp|max:10240',
        ]);

        if ($request->hasFile('custom_design_file')) {
            // 1. Delete all existing custom design images
            $existingIds = $order->custom_design_image_id;
            if (is_string($existingIds)) {
                $decoded = json_decode($existingIds, true);
                if (json_last_error() === JSON_ERROR_NONE) {
                    $existingIds = $decoded;
                }
            }
            if (is_array($existingIds) && ! empty($existingIds)) {
                $oldImages = UserImage::whereIn('id', $existingIds)->get();
                foreach ($oldImages as $oldImg) {
                    $this->deleteUserImageFile($oldImg);
                    $oldImg->delete();
                }
            }

            // 2. Upload the new single image
            $file = $request->file('custom_design_file');
            $imageName = time() . '_' . $file->getClientOriginalName();
            $file->storeAs('user_images', $imageName, 'public');

            $newUserImage = UserImage::create([
                'image_path' => $imageName,
            ]);

            // 3. Set custom_design_image_id as an array with only this new image ID
            $order->custom_design_image_id = [$newUserImage->id];
            $order->save();
        }

        return back()->with('success', 'تم استبدال صورة تصميم آخر بنجاح.');
    }

    /**
     * طباعة بوليصات الشحن (فردية أو جماعية)
     */
    public function printAWBs(Request $request)
    {
        $request->validate([
            'order_ids' => 'required|array',
            'order_ids.*' => 'exists:orders,id',
        ]);

        // نجلب أرقام بوليصات الشحن (logestechs_order_id) للطلبات المحددة، ونستثني الطلبات اللي لسا ما ترحلت
        $logestechsIds = Order::whereIn('id', $request->order_ids)
            ->whereNotNull('logestechs_order_id')
            ->pluck('logestechs_order_id')
            ->toArray();

        if (empty($logestechsIds)) {
            return response()->json(['success' => false, 'message' => 'الطلبات المحددة لم يتم ترحيلها لشركة التوصيل بعد (لا يوجد لها بوليصة).']);
        }

        // 🪄 السحر هون: بما إننا جمعنا الطلبات، ممكن طلبين يكون الهم نفس بوليصة الشحن، فبنشيل التكرار!
        $uniqueIds = array_values(array_unique($logestechsIds));

        // نضرب الـ API تبع الـ PDF
        $response = $this->printLogesTechsAWB($uniqueIds);

        if ($response['success']) {
            return response()->json(['success' => true, 'url' => $response['url']]);
        }

        return response()->json(['success' => false, 'message' => $response['message']], 422);
    }

    private function buildFinalDesignSvg(Order $order, int $internalImagesCount): string
    {
        $templatePath = public_path('svg-templates/book-final-design.svg');

        if (! file_exists($templatePath)) {
            return '';
        }

        $svg = file_get_contents($templatePath);

        $dash = 'ـــــــ';

        $giftMap = [
            'default' => 'موحد',
            'custom' => 'عبارة مخصصة',
            'none' => 'بدون عبارة',
        ];

        $arabicDigits = [
            '0' => '٠',
            '1' => '١',
            '2' => '٢',
            '3' => '٣',
            '4' => '٤',
            '5' => '٥',
            '6' => '٦',
            '7' => '٧',
            '8' => '٨',
            '9' => '٩',
        ];

        $toArabicNumerals = fn($num) => strtr((string) $num, $arabicDigits);

        // Convert Arabic logical-order text to visual-order presentation forms so that
        // Illustrator (which always renders text LTR) displays Arabic correctly without
        // requiring any preference changes. $hindo=false preserves Arabic-Indic numerals.
        $ar = new Arabic;
        $shape = fn(string $text): string => $ar->utf8Glyphs($text, 500, false);

        $replacements = [
            '>الاسفنج<' => '>' . e($shape($order->is_sponge ? 'مع اسفنج' : $dash)) . '<',
            '>الاسم<' => '>' . e($shape(! empty($order->username_ar) ? $order->username_ar : $dash)) . '<',
            '>مزخرف<' => '>' . e($shape($order->hasDecoration() ? 'مزخرف' : $dash)) . '<',
            '>صور<' => '>' . e($shape($internalImagesCount > 0 ? 'مع صور (' . $toArabicNumerals($internalImagesCount) . ')' : $dash)) . '<',
            '>عدد الورق<' => '>' . e($order->pages_number ? $toArabicNumerals($order->pages_number) : $shape($dash)) . '<',
            '>عبارة مخصصة<' => '>' . e($shape($giftMap[$order->gift_type] ?? $dash)) . '<',
        ];

        $svg = str_replace(array_keys($replacements), array_values($replacements), $svg);

        // Fix: RTL + right-anchor for long Arabic names
        $svg = str_replace(
            '<text class="cls-5" transform="translate(461.69 20.92)">',
            '<text class="cls-5" transform="translate(510 20.92)" text-anchor="end" direction="ltr" unicode-bidi="bidi-override">',
            $svg
        );

        return $svg;
    }

    private function buildDecorationSvg(Order $order, int $internalImagesCount): string
    {
        $templatePath = public_path('svg-templates/book-final-design-temp2.svg');
        if (! file_exists($templatePath)) {
            return '';
        }

        $svg = file_get_contents($templatePath);

        $dash = 'ـــــــ';

        $giftMap = [
            'default' => 'موحد',
            'custom' => 'عبارة مخصصة',
            'none' => 'بدون عبارة',
        ];

        $arabicDigits = [
            '0' => '٠',
            '1' => '١',
            '2' => '٢',
            '3' => '٣',
            '4' => '٤',
            '5' => '٥',
            '6' => '٦',
            '7' => '٧',
            '8' => '٨',
            '9' => '٩',
        ];

        $toArabicNumerals = fn($num) => strtr((string) $num, $arabicDigits);

        $ar = new Arabic;
        $shape = fn(string $text): string => $ar->utf8Glyphs($text, 500, false);

        // هنا حطينا المتغيرات تتطابق "بالحرف" مع اللي موجودة في ملف الـ SVG الجديد
        $replacements = [
            '>الاسم<' => '>' . e($shape(! empty($order->username_ar) ? $order->username_ar : $dash)) . '<',
            '>اهداء مخصص<' => '>' . e($shape($giftMap[$order->gift_type] ?? $dash)) . '<',
            '>عدد الورق<' => '>' . e($order->pages_number ? $toArabicNumerals($order->pages_number) : $shape($dash)) . '<',
            '>عدد الصور<' => '>' . e($shape($internalImagesCount > 0 ? 'مع صور (' . $toArabicNumerals($internalImagesCount) . ')' : $dash)) . '<',
            '>مع زخرفة<' => '>' . e($shape($order->hasDecoration() ? 'مزخرف' : $dash)) . '<',
        ];

        return str_replace(array_keys($replacements), array_values($replacements), $svg);
    }
}
