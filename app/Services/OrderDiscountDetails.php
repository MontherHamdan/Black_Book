<?php

namespace App\Services;

use App\Models\DiscountCode;
use App\Models\Order;
use App\Models\Plan;
use Illuminate\Database\Eloquent\Collection;

class OrderDiscountDetails
{
    /** @param Collection<int, Order> $orders Orders with discountCode.plan loaded. */
    public function forOrders(Collection $orders): array
    {
        $details = [];
        $groupStats = [];
        $ladder = null;

        foreach ($orders as $order) {
            $code = $order->discountCode;
            if ($code === null) {
                continue;
            }

            // A page can contain several orders using the same group code.
            $group = $code->is_group
                ? ($groupStats[$code->id] ??= $this->groupStats($code, $ladder ??= Plan::ladder()))
                : null;
            $locked = $order->group_pricing_batch_id !== null;
            $prices = $order->pricingSummary();

            $details[$order->id] = $prices + [
                'code' => $code->discount_code,
                'name' => $code->code_name,
                'is_group' => (bool) $code->is_group,
                'group_count' => $group['count'] ?? null,
                'required_count' => $group['required'] ?? null,
                'incomplete' => ! $locked && ($group['incomplete'] ?? false),
                'group_discount' => $locked ? $prices['discount_amount'] : ($group['discount'] ?? null),
                'locked' => $locked,
                'group_plans' => $group['plans'] ?? null,
                'group_target' => $group['target'] ?? null,
            ];
        }

        return $details;
    }

    public function groupStats(DiscountCode $code, ?Collection $ladder = null): array
    {
        $ladder ??= Plan::ladder();
        $count = $code->activeOrderCount();
        $expectedCount = $code->expected_order_count;
        $linkedPlan = $code->plan;
        $required = Plan::firstDiscountThreshold($linkedPlan, $ladder);
        $currentPlan = Plan::groupPlanFor($count, $linkedPlan, $ladder);
        $nextPlan = $ladder->firstWhere('min_orders', '>', $count);
        $planDetails = static fn (Plan $plan): array => [
            'title' => $plan->title,
            'range' => $plan->min_orders === null ? null : $plan->rangeLabel(),
        ];
        $linkedStatus = match (true) {
            $linkedPlan === null => null,
            $ladder->isEmpty() || $linkedPlan->covers($count) => 'applied',
            $linkedPlan->min_orders === null => 'no_range',
            $count < $linkedPlan->min_orders => 'pending',
            default => 'passed',
        };

        return [
            'count' => $count,
            'required' => $required,
            'discount' => max(0, (float) ($currentPlan?->discount_price ?? 0)),
            'incomplete' => $required !== null && $count < $required,
            'target' => $expectedCount === null ? null : [
                'count' => $expectedCount,
                'remaining' => max(0, $expectedCount - $count),
            ],
            'plans' => [
                'current' => $currentPlan ? $planDetails($currentPlan) : null,
                'next' => $nextPlan ? $planDetails($nextPlan) + ['remaining' => $nextPlan->min_orders - $count] : null,
                'linked' => $linkedPlan ? $planDetails($linkedPlan) + [
                    'status' => $linkedStatus,
                    'remaining' => match ($linkedStatus) {
                        'pending' => $linkedPlan->min_orders - $count,
                        'applied', 'passed' => 0,
                        default => null,
                    },
                ] : null,
            ],
        ];
    }
}
