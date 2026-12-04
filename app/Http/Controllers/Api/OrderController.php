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
        $data = app(\App\Services\OrderInput::class)->validate($request);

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
            $data['customer_edit_enabled'] = true;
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
