<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Order;
use App\Models\UserImage;
use App\Services\CustomerAccountService;
use App\Services\InventorySashes\CustomerWearOrders;
use App\Support\CustomerPhone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CustomerController extends Controller
{
    public function login(Request $request, CustomerAccountService $accounts)
    {
        $data = $request->validate([
            'phone' => 'required|string|max:30',
            'name' => 'required_without:password|nullable|string|max:255',
            'password' => 'nullable|string|max:255',
        ], ['name.required_without' => 'أدخل الاسم الذي استخدمته عند الطلب.']);
        $phone = CustomerPhone::normalize($data['phone']);

        return DB::transaction(function () use ($accounts, $data, $phone) {
            $customer = Customer::where('phone', $phone)->lockForUpdate()->first();
            $password = $data['password'] ?? null;

            if ($password === null) {
                if (! $customer || $customer->password_changed_at !== null
                    || Str::squish($data['name']) !== Str::squish($customer->name)
                    || ! Hash::check($phone, $customer->password)) {
                    throw ValidationException::withMessages(['name' => 'تعذّر تسجيل الدخول. تأكد من الاسم ورقم الهاتف المستخدمين عند الطلب.']);
                }
            } else {
                if ($customer && $customer->password_changed_at === null) {
                    try {
                        $password = CustomerPhone::normalize($password);
                    } catch (ValidationException $e) { /* Check the supplied password below. */ }
                }
                if (! $customer || ! Hash::check($password, $customer->password)) {
                    throw ValidationException::withMessages(['phone' => 'رقم الهاتف أو كلمة السر غير صحيحة.']);
                }
            }

            return response()->json(['customer' => $customer, 'customer_token' => $accounts->token($customer)]);
        }, 3);
    }

    private function customer(): Customer
    {
        return app(CustomerAccountService::class)->current();
    }

    public function profile()
    {
        return response()->json(['customer' => $this->customer()]);
    }

    public function updateProfile(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:255']);
        $this->customer()->update($data);

        return $this->profile();
    }

    public function password(Request $request)
    {
        $data = $request->validate([
            'current_password' => 'required|string|max:255',
            'password' => 'required|string|min:8|max:255|confirmed',
        ]);
        $customer = $this->customer();
        DB::transaction(function () use ($customer, $data) {
            $locked = Customer::whereKey($customer->id)->lockForUpdate()->firstOrFail();
            if (! Hash::check($data['current_password'], $locked->password)) {
                throw ValidationException::withMessages(['current_password' => 'كلمة السر الحالية غير صحيحة.']);
            }
            $locked->update(['password' => Hash::make($data['password']), 'password_changed_at' => now()]);
            // Keep this session; sign out other devices after changing the password.
            $locked->tokens()->where('id', '!=', $customer->currentAccessToken()->id)->delete();
        });

        return response()->json(['message' => 'تم تغيير كلمة السر بنجاح.']);
    }

    public function logout()
    {
        $this->customer()->currentAccessToken()->delete();

        return response()->noContent();
    }

    private function summary(Order $order): array
    {
        return [
            'id' => $order->id, 'status' => $order->status,
            'created_at' => $order->created_at?->toIso8601String(),
            'updated_at' => $order->updated_at?->toIso8601String(),
            'customer_edit_enabled' => (bool) $order->customer_edit_enabled,
            'customer_edited_at' => $order->customer_edited_at?->toIso8601String(),
            'edit_version' => app(\App\Services\CustomerOrderEditing::class)->version($order),
            'name' => $order->username_ar, 'product' => $order->bookType?->name_ar,
            'total' => $order->final_price_with_discount ?? $order->final_price,
            'group_pricing' => $order->groupPricingSummary(),
        ];
    }

    public function orders(CustomerWearOrders $wear)
    {
        $customer = $this->customer();
        // Paginate the combined timeline first. Each table has its own ID sequence.
        $timeline = $customer->orders()->selectRaw("id, created_at, 'book' as kind")->toBase()
            ->unionAll($wear->ownedBy($customer)->selectRaw("id, created_at, 'wear' as kind"));
        $orders = DB::query()->fromSub($timeline, 'timeline')
            ->orderByDesc('created_at')->orderByDesc('id')->orderByDesc('kind')->paginate(12);
        $rows = $orders->getCollection();
        $books = $customer->orders()->with(['bookType', 'discountCode.plan'])
            ->whereIn('id', $rows->where('kind', 'book')->pluck('id'))->get()->keyBy('id');
        $clothes = $wear->summaries($customer, $rows->where('kind', 'wear')->pluck('id'));
        $orders->setCollection($rows->map(function ($row) use ($books, $clothes) {
            if ($row->kind === 'wear') {
                return $clothes->get($row->id);
            }
            $book = $books->get($row->id);

            return $book ? $this->summary($book) : null;
        })->filter()->values());

        return response()->json($orders);
    }

    public function wearOrder(CustomerWearOrders $wear, int $id)
    {
        $order = $wear->summaries($this->customer(), collect([$id]), withDetails: true)->first();
        abort_unless($order, 404);

        return response()->json(['order' => $order]);
    }

    public function show(Request $request, $id)
    {
        $customer = $this->customer();
        $order = $customer->orders()->with([
            'bookType', 'bookColor', 'bookDesign', 'bookDecoration', 'discountCode',
            'university', 'universityMajor', 'diploma', 'diplomaMajor',
            'governorate', 'city', 'area', 'deliveryUniversity',
        ])->findOrFail($id);
        // Explicit customer-facing fields: never return staff notes, commissions or designer files.
        $details = $order->only([
            'username_ar', 'username_en', 'user_phone_number', 'pages_number', 'is_sponge',
            'gift_type', 'gift_title', 'svg_title', 'note', 'decoration_note',
            'product_question', 'product_answer', 'additional_images_placement',
            'delivery_target', 'delivery_number_one', 'delivery_number_two',
            'final_price', 'final_price_with_discount', 'is_with_additives',
        ]);
        foreach (['bookColor', 'bookDesign', 'bookDecoration', 'university', 'universityMajor', 'diploma', 'diplomaMajor', 'governorate', 'city', 'area', 'deliveryUniversity'] as $relation) {
            $item = $order->$relation;
            $details[$relation] = $item?->name_ar ?? $item?->name ?? $item?->design_name;
        }
        $ids = function ($value): array {
            for ($i = 0; $i < 2 && is_string($value); $i++) {
                $value = json_decode($value, true);
            }

            return is_array($value) ? $value : [];
        };
        $imageIds = array_filter(array_merge(
            [$order->front_image_id, $order->transparent_printing_id],
            $ids($order->back_image_ids), $ids($order->additional_image_id), $ids($order->custom_design_image_id)
        ));
        $images = empty($imageIds) ? [] : UserImage::whereIn('id', $imageIds)->get()->map(function ($image) use ($request) {
            $path = $image->image_path;
            if (! $path) {
                return null;
            }
            if (preg_match('#^https?://#', $path)) {
                $storedPath = parse_url($path, PHP_URL_PATH);
                if (! is_string($storedPath) || ! str_starts_with($storedPath, '/storage/user_images/')) {
                    return ['id' => $image->id, 'url' => $path, 'name' => 'صورة الطلب'];
                }
                $path = $storedPath;
            }
            $path = ltrim($path, '/');
            if (! str_starts_with($path, 'storage/')) {
                $path = 'storage/'.(str_starts_with($path, 'user_images/') ? '' : 'user_images/').$path;
            }

            // Customer uploads live on the API host, independently of the storefront asset URL.
            return ['id' => $image->id, 'url' => $request->getSchemeAndHttpHost().'/'.$path, 'name' => 'صورة الطلب'];
        })->filter()->values()->all();
        foreach (['customDecorationUpload', 'customGiftUpload'] as $relation) {
            if ($upload = $order->$relation) {
                $images[] = ['id' => $upload->id, 'url' => URL::temporarySignedRoute('api.custom-designs.preview', now()->addMinutes(10), ['upload' => $upload->id]), 'name' => $upload->original_name, 'mime_type' => $upload->mime_type];
            }
        }

        $checkout = null;
        if ($request->boolean('checkout') && $order->customer_edit_enabled) {
            $page = \App\Models\PageOption::where('pages', $order->pages_number)->first();
            $discount = $order->discountCode;
            $checkout = [
                'customer' => $customer->only(['name', 'phone']),
                'product' => $order->bookType?->only(['id', 'name_ar', 'image', 'price', 'question_enabled', 'question_text', 'question_required']),
                'color' => $order->bookColor?->only(['id', 'name_ar', 'image', 'color_code']),
                'design' => $order->bookDesign?->only(['id', 'design_name', 'image', 'is_image_required']),
                'quote' => $order->svg?->only(['id', 'title', 'svg_code']),
                'decoration' => $order->bookDecoration?->only(['id', 'name', 'image']),
                'page_label' => $page?->label,
                'page_extra' => $page?->extra_price,
                'discount' => $discount ? [
                    'id' => $discount->id,
                    'code' => $discount->discount_code,
                    'is_group' => (bool) $discount->is_group,
                    ...$discount->effectiveDiscount(),
                ] : null,
            ];
        }

        return response()->json(['order' => array_merge($this->summary($order), ['details' => $details, 'images' => $images, 'edit_checkout' => $checkout,
            'edit_data' => $order->customer_edit_enabled ? app(\App\Services\CustomerOrderEditing::class)->data($order) : null])]);
    }

    public function invoice(Request $request, $id)
    {
        $order = $this->customer()->orders()->findOrFail($id);

        $request->validate(['parent_origin' => 'nullable|string|max:255']);
        $origin = $request->input('parent_origin');
        $embed = null;
        if ($origin !== null) {
            $parts = parse_url($origin);
            $canonical = isset($parts['scheme'], $parts['host']) ? $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '') : null;
            abort_unless(in_array($parts['scheme'] ?? '', ['http', 'https'], true) && $origin === $canonical, 422);
            $embed = URL::temporarySignedRoute('api.orders.invoice.pdf', now()->addMinutes(10), [
                'id' => $order->id, 'preview' => 1, 'embed' => 1, 'parent_origin' => $origin,
            ]);
        }
        return response()->json([
            'embed' => $embed,
            'pdf' => URL::temporarySignedRoute('api.orders.invoice.pdf', now()->addMinutes(10), ['id' => $order->id]),
            'image' => URL::temporarySignedRoute('api.orders.invoice.image', now()->addMinutes(10), ['id' => $order->id]),
            'preview' => URL::temporarySignedRoute('api.orders.invoice.pdf', now()->addMinutes(10), ['id' => $order->id, 'preview' => 1]),
        ]);
    }
}
