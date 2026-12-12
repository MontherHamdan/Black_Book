<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DiscountCode;
use App\Models\Order;
use App\Models\SvgName;
use App\Services\OrderInput;
use App\Services\OrderPricingService;
use App\Services\CustomDesignOrderService;
use App\Support\ArabicNameNormalizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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
        $discountId = $request->validate(['discount_code_id' => 'nullable|integer'])['discount_code_id'] ?? null;
        $input = app(OrderInput::class);
        $accounts = app(\App\Services\CustomerAccountService::class);
        [$order, $customer, $token] = DB::transaction(function () use ($request, $discountId, $input, $accounts) {
            $code = $discountId === null ? null : DiscountCode::lockForUpdate()->find($discountId);
            $data = $input->validate($request, validateDelivery: ! $code?->is_group);
            $data['status'] = Order::STATUS_NEW_ORDER;
            $data['back_image_ids'] = json_encode($data['back_image_ids'] ?? []);
            $data['transparent_printing_ids'] = json_encode($data['transparent_printing_ids'] ?? []);
            $data['address'] = '';

            $customer = $accounts->forCheckout($request, $data);
            unset($data['customer_password']);
            $data['customer_id'] = $customer->id;
            $order = ! empty($data['submission_key'])
                ? $customer->orders()->withTrashed()->where('submission_key', $data['submission_key'])->first()
                : null;
            abort_if($order?->trashed(), 409, 'تم حذف هذا الطلب. ابدأ طلباً جديداً.');
            if (! $order) {
                if (! empty($data['discount_code_id'])) {
                    $message = $code ? $code->availabilityError() : 'كود الخصم غير موجود.';
                    if ($message !== null) {
                        throw ValidationException::withMessages(['discount_code_id' => $message]);
                    }
                }
                if ($code?->is_group) {
                    $data += $input->groupDelivery($code);
                }
                $validation = $this->pricingService->validateFrontendPrices(
                    $data, $data['final_price'] ?? null,
                    $code?->is_group ? null : ($data['final_price_with_discount'] ?? null),
                    true
                );
                if (! $validation['is_valid']) {
                    throw ValidationException::withMessages([
                        'final_price' => 'تغيّر السعر أو خصم المجموعة. راجع السعر وأعد التحقق من الكود قبل تأكيد الطلب.',
                    ]);
                }
                $data['final_price'] = $validation['calculated_prices']['base_price'];
                $data['final_price_with_discount'] = $validation['calculated_prices']['price_with_discount'];
            }
            $data['customer_edit_enabled'] = true;
            $order ??= app(CustomDesignOrderService::class)->create($data);
            $token = $accounts->current()?->is($customer) ? null : $accounts->token($customer);

            return [$order, $customer, $token];
        }, 3);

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

            'group_pricing' => $order->groupPricingSummary(),
            'pricing' => [
                'final_price' => $order->final_price,
                'final_price_with_discount' => $order->final_price_with_discount,
            ],
        ], 201);
    }
}
