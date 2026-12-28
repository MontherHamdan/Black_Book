<?php

namespace App\Services;

use App\Models\DiscountCode;
use App\Models\Order;
use App\Models\Plan;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as Rows;
use Illuminate\Support\Facades\DB;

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

            $details[$order->id] = $this->details($code, $group, $prices, $locked);
        }

        return $details;
    }

    /** Only load the codes on this page. Group size is independent of search, page and production stage. */
    public function forWorkshopOrders(Rows $orders): array
    {
        $ids = $orders->pluck('discount_code_id')->filter()->unique();
        if ($ids->isEmpty()) {
            return [];
        }

        $codes = DiscountCode::with('plan')->whereIn('id', $ids)->get()->keyBy('id');
        $counts = DB::table('workshop_orders')->whereIn('discount_code_id', $ids)->where('is_group', true)
            ->groupBy('discount_code_id')->selectRaw('discount_code_id, COUNT(*) AS qty')->pluck('qty', 'discount_code_id');
        $groups = [];
        $ladder = null;
        $details = [];
        foreach ($orders as $order) {
            $code = $codes->get($order->discount_code_id);
            if (! $code || $order->subtotal_cents === null) {
                continue;
            }
            $group = $code->is_group
                ? ($groups[$code->id] ??= $this->groupStats($code, $ladder ??= Plan::ladder(), (int) $counts->get($code->id, 0)))
                : null;
            // The order keeps the submitted code and applied price even if its group moves up a tier later.
            $prices = [
                'original_price' => $order->subtotal_cents / 100,
                'discount_amount' => $order->discount_cents / 100,
                'applied_price' => \App\Services\InventorySashes\WorkshopPayment::total($order) / 100,
            ];
            $details[$order->id] = ['code' => $order->coupon ?? $code->discount_code]
                + $this->details($code, $group, $prices, $order->shipment_id !== null);
        }

        return $details;
    }

    /** A code opened outside an order has no single student's price to show. */
    public function forWorkshopCode(DiscountCode $code, int $count, ?Collection $ladder = null): array
    {
        $group = $code->is_group ? $this->groupStats($code, $ladder, $count) : null;

        return $this->details($code, $group, [], false) + [
            'summary' => [
                'count' => $count,
                'value' => $group['discount'] ?? (float) $code->discount_value,
                'percent' => ! $code->is_group && $code->discount_type === 'percentage',
            ],
        ];
    }

    private function details(DiscountCode $code, ?array $group, array $prices, bool $locked): array
    {
        return $prices + [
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

    public function groupStats(DiscountCode $code, ?Collection $ladder = null, ?int $count = null): array
    {
        $ladder ??= Plan::ladder();
        $count ??= $code->activeOrderCount();
        $expectedCount = $code->expected_order_count;
        $linkedPlan = $code->plan;
        $required = Plan::firstDiscountThreshold($linkedPlan, $ladder);
        // Before plan ranges existed, the threshold was the linked plan's person_number.
        $linkedMinimum = $ladder->isEmpty() ? $required : $linkedPlan?->min_orders;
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
                    'required_count' => $linkedMinimum,
                    'complete' => $linkedMinimum === null ? null : $count >= $linkedMinimum,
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
