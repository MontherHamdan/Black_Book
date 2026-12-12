<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DiscountCode;
use Illuminate\Http\Request;

class DiscountCodeController extends Controller
{
    /**
     * Check whether a discount code is valid and return its details.
     *
     * GET /api/v1/discount_codes/check?code=XXXXX
     */
    public function check(Request $request)
    {
        $request->validate([
            'code' => 'required|string',
        ]);

        $discount = DiscountCode::with(['plan', 'university', 'governorate', 'city', 'area'])
            ->where('discount_code', strtoupper($request->code))
            ->first();

        if (! $discount) {
            return response()->json([
                'success' => false,
                'message' => 'Discount code not found.',
            ], 404);
        }

        if ($message = $discount->availabilityError()) {
            return response()->json(['success' => false, 'message' => $message], 422);
        }

        $count = $discount->is_group ? $discount->orders()->notCanceled()->count() : null;
        $effectiveDiscount = $discount->effectiveDiscount($count === null ? null : $count + 1);
        // Open ladder-priced groups change price as members join; the code's own plan is only shown to the customer.
        $provisional = app(\App\Services\GroupPricing::class)->managed($discount);
        $deliveryTarget = $discount->deliveryTarget();
        $deliveryLocation = match ($deliveryTarget) {
            'university' => $discount->university?->name,
            'home' => implode(' - ', array_filter([$discount->governorate?->name_ar, $discount->city?->name_ar, $discount->area?->name_ar])),
            default => null,
        };

        return response()->json([
            'success' => true,
            'message' => 'Discount code is valid.',
            'id' => $discount->id,
            'discount_code' => $discount->discount_code,
            'discount_value' => $effectiveDiscount['value'],
            'discount_type' => $effectiveDiscount['type'],
            'code_name' => $discount->code_name,
            'group_order_count' => $count,
            'group_price_provisional' => $provisional,
            'tiers' => $provisional ? \App\Models\Plan::ladderTiers() : null,
            'plan' => $discount->is_group && $discount->plan ? $discount->plan->only([
                'id', 'title', 'features', 'book_price', 'min_orders', 'max_orders', 'discount_price',
            ]) : null,
            'is_group' => (bool) $discount->is_group,
            'user_phone_number' => $discount->user_phone_number,
            'delivery_number_two' => $discount->delivery_number_two,
            'delivery_target' => $deliveryTarget,
            'delivery_location' => $deliveryLocation,
            'university_id' => $discount->university_id,
            'governorate_id' => $discount->governorate_id,
            'city_id' => $discount->city_id,
            'area_id' => $discount->area_id,
        ]);
    }
}
