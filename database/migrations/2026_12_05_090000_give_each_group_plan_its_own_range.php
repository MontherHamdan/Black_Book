<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Each plan now owns one order-count range and its own per-order discount (discount_price).
        // Existing plans start without a range: they stay display-only until an admin sets one,
        // and until any plan has a range, group codes keep their own plan's flat discount.
        Schema::table('plans', function (Blueprint $table) {
            $table->unsignedInteger('min_orders')->nullable();
            $table->unsignedInteger('max_orders')->nullable();
        });

        // Closed groups never reprice. Store the discount they report today, so moving pricing to
        // per-plan ranges cannot change what the dashboard shows for them.
        DB::table('discount_codes')->where('is_group', true)->whereNotNull('group_locked_at')
            ->whereNull('locked_discount')->orderBy('id')->each(function ($code) {
                $plan = $code->plan_id ? DB::table('plans')->find($code->plan_id) : null;
                DB::table('discount_codes')->where('id', $code->id)
                    ->update(['locked_discount' => $this->previousDiscount($plan, (int) $code->locked_order_count)]);
            });
    }

    public function down(): void
    {
        Schema::table('plans', fn (Blueprint $table) => $table->dropColumn(['min_orders', 'max_orders']));
    }

    // Same result the previous Plan::discountForCount() gave for this plan and order count.
    private function previousDiscount(?object $plan, int $count): float
    {
        if (! $plan) return 0.0;
        $tiers = json_decode($plan->tiers ?? 'null', true);
        if (! $tiers) return max(0, (float) $plan->discount_price);
        foreach ($tiers as $tier) {
            if ($count >= $tier['min_orders'] && ($tier['max_orders'] === null || $count <= $tier['max_orders'])) {
                return max(0, (float) $tier['discount']);
            }
        }

        return 0.0;
    }
};
