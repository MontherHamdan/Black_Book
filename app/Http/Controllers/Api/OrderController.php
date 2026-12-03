<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\SvgName;
use App\Services\OrderPricingService;
use App\Services\CustomDesignOrderService;
use App\Support\ArabicNameNormalizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    protected $pricingService;

    public function __construct(OrderPricingService $pricingService)
    {
        $this->pricingService = $pricingService;
    }

    /**
     * Store a newly created order in storage.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'customer_password' => 'nullable|string|max:255',
            'submission_key' => 'nullable|uuid',
            'user_gender' => 'required|in:male,female,group',
            'discount_code_id' => 'nullable|exists:discount_codes,id',
            'book_type_id' => 'required|exists:book_types,id',
            'book_color_id' => 'nullable|exists:book_type_colors,id',

            // تصميم
            'book_design_id' => 'nullable|exists:book_designs,id',
            'custom_design_image_id' => 'nullable|array',
            'custom_design_image_id.*' => 'exists:user_images,id',

            'front_image_id' => 'nullable|exists:user_images,id',
            'book_decorations_id' => 'nullable|exists:book_decorations,id',
            'decoration_note' => 'nullable|string|max:255',
            'custom_decoration_upload_id' => 'nullable|uuid|exists:custom_design_uploads,id|prohibits:book_decorations_id',
            'custom_gift_upload_id' => ['nullable', 'uuid', 'exists:custom_design_uploads,id', Rule::prohibitedIf($request->input('gift_type') !== 'custom')],
            'design_upload_token' => 'nullable|uuid|required_with:custom_decoration_upload_id,custom_gift_upload_id',

            'back_image_ids' => 'nullable|array',
            'back_image_ids.*' => 'exists:user_images,id',

            'user_type' => 'required|in:university,diploma',
            'username_ar' => 'required|string|max:255',
            'username_en' => 'required|string|max:255',

            'svg_id' => 'nullable|exists:svgs,id',
            'svg_title' => 'nullable|string|max:255',
            'note' => 'nullable|string',
            'product_answer' => 'nullable|string|max:1000',
            'product_question' => 'nullable|string|max:500',
            'user_phone_number' => 'required|string|max:20',
            'is_sponge' => 'required|boolean',
            'pages_number' => 'required|integer',

            // 🔥 تصحيح 1: تعديل الاسم ليطابق الداتابيس و Postman
            'additional_image_id' => 'nullable|array',
            'additional_image_id.*' => 'exists:user_images,id',
            'additional_images_placement' => 'nullable|string|in:distributed,beginning',

            // 🔥 تصحيح 2: تعديل الاسم والنوع (مفرد وليس مصفوفة لأنه BigInt)
            'transparent_printing_id' => 'nullable|exists:user_images,id',

            'delivery_number_one' => 'required|string|max:20',
            'delivery_number_two' => 'nullable|string|max:20',

            // 🚚 وجهة التوصيل
            'delivery_target' => 'required|in:home,university',

            // إذا كانت الوجهة بيت → محافظة / مدينة / منطقة مطلوبة
            'governorate_id' => 'nullable|exists:governorates,id',
            'city_id' => 'nullable|exists:cities,id',
            'area_id' => 'nullable|exists:areas,id',

            // إذا كانت الوجهة جامعة → جامعة التوصيل مطلوبة
            'delivery_university_id' => 'nullable|exists:universities,id',
            // 'address' => 'nullable|string',

            'final_price' => 'nullable|numeric|min:0',
            'final_price_with_discount' => 'nullable|numeric|min:0',

            'status' => 'nullable|in:new_order,needs_modification,preparing,shipping,completed,canceled,Pending,Received,Out for Delivery',

            'gift_type' => 'required|in:default,custom,none',
            'gift_title' => ['nullable', 'string', Rule::requiredIf($request->input('gift_type') === 'custom' && ! $request->filled('custom_gift_upload_id'))],
            'is_with_additives' => 'nullable|boolean',

            'university_id' => 'required_if:user_type,university|prohibited_if:user_type,diploma|exists:universities,id',
            'university_major_id' => 'required_if:user_type,university|prohibited_if:user_type,diploma|exists:majors,id',

            'diploma_id' => 'required_if:user_type,diploma|prohibited_if:user_type,university|exists:diplomas,id',
            'diploma_major_id' => 'required_if:user_type,diploma|prohibited_if:user_type,university|exists:diploma_majors,id',
        ]);

        $validator->after(function ($validator) use ($request) {
            $bookDesignId = $request->input('book_design_id');

            $customDesignImageIds = $request->input('custom_design_image_id', []);
            if (is_null($customDesignImageIds)) {
                $customDesignImageIds = [];
            }

            // المرفوض الوحيد
            if (empty($bookDesignId) && empty($customDesignImageIds)) {
                $msg = 'You must choose a ready-made design (book_design_id) or upload custom design images (custom_design_image_id). Both cannot be empty.';
                $validator->errors()->add('book_design_id', $msg);
                $validator->errors()->add('custom_design_image_id', $msg);
            }

            // 1) منطق وجهة التوصيل
            $deliveryTarget = $request->input('delivery_target');
            if ($deliveryTarget === 'home') {
                if (empty($request->input('governorate_id'))) {
                    $validator->errors()->add('governorate_id', 'The governorate is required when delivery target is home.');
                }
                if (empty($request->input('city_id'))) {
                    $validator->errors()->add('city_id', 'The city is required when delivery target is home.');
                }
                if (empty($request->input('area_id'))) {
                    $validator->errors()->add('area_id', 'The area is required when delivery target is home.');
                }
            } elseif ($deliveryTarget === 'university') {
                if (empty($request->input('delivery_university_id'))) {
                    $validator->errors()->add('delivery_university_id', 'The delivery university is required when delivery target is university.');
                }
            }

            // 2) منطق university / diploma + majors
            $userType = $request->input('user_type');

            if ($userType === 'university') {
                $universityId = $request->input('university_id');
                $universityMajorId = $request->input('university_major_id');

                if ($universityId && $universityMajorId) {
                    $exists = DB::table('majors')
                        ->where('id', $universityMajorId)
                        ->where('university_id', $universityId)
                        ->exists();

                    if (! $exists) {
                        $validator->errors()->add(
                            'university_major_id',
                            'The specialisation is not specific to a particular university.'
                        );
                    }
                }
            }

            if ($userType === 'diploma') {
                $diplomaId = $request->input('diploma_id');
                $diplomaMajorId = $request->input('diploma_major_id');

                if ($diplomaId && $diplomaMajorId) {
                    $exists = DB::table('diploma_majors')
                        ->where('id', $diplomaMajorId)
                        ->where('diploma_id', $diplomaId)
                        ->exists();

                    if (! $exists) {
                        $validator->errors()->add(
                            'diploma_major_id',
                            'The specialisation does not follow the specific diploma programme.'
                        );
                    }
                }
            }
        });

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $data = $validator->validated();
        $product = \App\Models\BookType::findOrFail($data['book_type_id']);
        $answer = trim($data['product_answer'] ?? '');
        if ($product->question_enabled) {
            if (($data['product_question'] ?? null) !== $product->question_text) {
                throw \Illuminate\Validation\ValidationException::withMessages(['product_answer' => 'تم تحديث سؤال المنتج، يرجى إعادة اختيار المنتج والإجابة عن السؤال الحالي.']);
            }
            if ($product->question_required && $answer === '') {
                throw \Illuminate\Validation\ValidationException::withMessages(['product_answer' => 'يرجى الإجابة عن سؤال المنتج.']);
            }
            $data['product_question'] = $product->question_text;
            $data['product_answer'] = $answer !== '' ? $answer : null;
        } else {
            $data['product_question'] = null;
            $data['product_answer'] = null;
        }


        $data['book_design_id'] = $data['book_design_id'] ?? null;
        $data['custom_design_image_id'] = $data['custom_design_image_id'] ?? [];

        if (! array_key_exists('book_design_id', $data)) {
            $data['book_design_id'] = null;
        }
        if ($data['gift_type'] !== 'custom') {
            $data['gift_title'] = null;
        }

        // default متوافق مع الداتا الحالية
        $data['status'] = $data['status'] ?? Order::STATUS_NEW_ORDER;

        // ========================================
        // SERVER-SIDE PRICE CALCULATION & VALIDATION
        // ========================================

        // Store frontend prices if provided (for validation)
        $frontendBasePrice = $data['final_price'] ?? null;
        $frontendDiscountedPrice = $data['final_price_with_discount'] ?? null;

        // If frontend provided prices, validate them
        if ($frontendBasePrice !== null || $frontendDiscountedPrice !== null) {
            $validation = $this->pricingService->validateFrontendPrices(
                $data,
                $frontendBasePrice,
                $frontendDiscountedPrice
            );

            if (! $validation['is_valid']) {
                return response()->json([
                    'message' => 'Price validation failed. Please refresh and try again.',
                    'errors' => [
                        'final_price' => ['The calculated price does not match the server configuration.'],
                    ],
                ], 422);
            }

            $calculatedPrices = $validation['calculated_prices'];
        } else {
            $calculatedPrices = $this->pricingService->calculateOrderPrices($data);
        }

        // ALWAYS use server-calculated prices (ignore frontend values)
        $data['final_price'] = $calculatedPrices['base_price'];
        $data['final_price_with_discount'] = $calculatedPrices['price_with_discount'];

        $data['back_image_ids'] = json_encode($data['back_image_ids'] ?? []);
        $data['transparent_printing_ids'] = json_encode($data['transparent_printing_ids'] ?? []);

        

        $data['address'] = $data['address'] ?? '';

        $accounts = app(\App\Services\CustomerAccountService::class);
        [$order, $customer, $token] = DB::transaction(function () use ($request, $data, $accounts) {
            $customer = $accounts->forCheckout($request, $data);
            unset($data['customer_password']);
            $data['customer_id'] = $customer->id;
            $order = ! empty($data['submission_key'])
                ? $customer->orders()->withTrashed()->where('submission_key', $data['submission_key'])->first()
                : null;
            abort_if($order?->trashed(), 409, 'تم حذف هذا الطلب. ابدأ طلباً جديداً.');
            $order ??= app(CustomDesignOrderService::class)->create($data);
            return [$order, $customer, $accounts->current() ? null : $accounts->token($customer)];
        });

        $firstArabicName = ArabicNameNormalizer::firstArabicName($order->username_ar ?? '');

        if (! empty($firstArabicName)) {
            $normalized = ArabicNameNormalizer::normalize($firstArabicName);

            SvgName::firstOrCreate(
                ['normalized_name' => $normalized],
                [
                    'name' => $firstArabicName,
                    'svg_id' => null,
                ]
            );
        }

        return response()->json([
            'message' => 'Order created successfully.',
            'customer' => $customer,
            'customer_token' => $token,
            'order' => $order->fresh(['customDecorationUpload', 'customGiftUpload']),

            'pricing' => [
                'final_price' => $order->final_price,
                'final_price_with_discount' => $order->final_price_with_discount,
            ],
        ], 201);
    }
}
