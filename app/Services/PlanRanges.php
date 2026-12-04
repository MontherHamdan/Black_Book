<?php

namespace App\Services;

use App\Models\Plan;
use Illuminate\Validation\ValidationException;

class PlanRanges
{
    /**
     * Validates one plan's order range and per-order discount. Ranges of different plans must not
     * overlap; gaps are allowed and mean "no discount". Call inside the transaction that saves the plan.
     */
    public static function validate(array $input, ?int $ignorePlanId = null): array
    {
        $data = validator($input, [
            'min_orders' => 'required|integer|min:1|max:1000000',
            'max_orders' => 'nullable|integer|gte:min_orders|max:1000000',
            'discount_price' => 'required|numeric|min:0|max:999999.99',
        ], [
            'min_orders.required' => 'أدخل بداية مدى الخطة (من عدد طلبات).',
            'max_orders.gte' => 'نهاية المدى يجب أن تكون أكبر من أو تساوي بدايته.',
            'discount_price.required' => 'أدخل قيمة الخصم لكل طلب.',
        ])->validate();

        $min = (int) $data['min_orders'];
        $max = isset($data['max_orders']) ? (int) $data['max_orders'] : null;
        $clash = Plan::ranged()
            ->when($ignorePlanId, fn ($query) => $query->whereKeyNot($ignorePlanId))
            ->when($max !== null, fn ($query) => $query->where('min_orders', '<=', $max))
            ->where(fn ($query) => $query->whereNull('max_orders')->orWhere('max_orders', '>=', $min))
            ->lockForUpdate()->orderBy('min_orders')->first();
        if ($clash) {
            throw ValidationException::withMessages(['min_orders' => "مدى هذه الخطة يتداخل مع خطة «{$clash->title}» ({$clash->rangeLabel()}). عدّل الحدود حتى لا يتداخل مدى خطتين."]);
        }

        return ['min_orders' => $min, 'max_orders' => $max, 'discount_price' => round((float) $data['discount_price'], 2)];
    }
}
