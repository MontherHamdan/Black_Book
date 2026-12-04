<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

class PlanTiers
{
    public static function validate(array $tiers): array
    {
        validator(['tiers' => $tiers], [
            'tiers' => 'required|array|min:1|max:50',
            'tiers.*.min_orders' => 'required|integer|min:1|max:1000000',
            'tiers.*.max_orders' => 'nullable|integer|min:1|max:1000000',
            'tiers.*.discount' => 'required|numeric|min:0|max:999999.99',
        ])->validate();
        $tiers = array_map(fn ($tier) => ['min_orders' => (int) $tier['min_orders'],
            'max_orders' => isset($tier['max_orders']) && $tier['max_orders'] !== '' ? (int) $tier['max_orders'] : null,
            'discount' => round((float) $tier['discount'], 2)], $tiers);
        usort($tiers, fn ($a, $b) => $a['min_orders'] <=> $b['min_orders']);
        foreach ($tiers as $i => $tier) {
            $previous = $tiers[$i - 1] ?? null;
            if (($tier['max_orders'] !== null && $tier['max_orders'] < $tier['min_orders'])
                || ($previous && ($previous['max_orders'] === null || $tier['min_orders'] !== $previous['max_orders'] + 1))
                || ($previous && $tier['discount'] < $previous['discount'])
                || ($i === count($tiers) - 1 && $tier['max_orders'] !== null)) {
                throw ValidationException::withMessages(['tiers' => 'رتّب شرائح متصلة دون تداخل، بخصم لا ينقص مع زيادة العدد، واترك الحد الأعلى لآخر شريحة فارغاً.']);
            }
        }
        return $tiers;
    }
}
