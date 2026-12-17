<?php

namespace App\Services;

use App\Models\DiscountCode;
use App\Models\Order;
use App\Models\Plan;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GroupPricing
{
    // A code uses ladder pricing once plans have ranges. Shipment approval belongs to its orders.
    public function managed(?DiscountCode $code): bool
    {
        return $code && $code->is_group && Plan::hasRanges();
    }

    /**
     * Applies a plan change and reprices every open group in one transaction. Locks group codes
     * before plans: the same order checkout uses, so the two cannot deadlock.
     */
    public function changeLadder(callable $change): void
    {
        DB::transaction(function () use ($change) {
            $codes = DiscountCode::where('is_group', true)->orderBy('id')->lockForUpdate()->get();
            $change();
            $workshop = \Illuminate\Support\Facades\Schema::hasColumn('workshop_orders', 'shipment_id')
                ? app(\App\Services\InventorySashes\WorkshopPricing::class) : null;
            foreach ($codes as $code) {
                $this->reprice($code);
                $workshop?->reprice($code);
            }
        }, 3);
    }

    public function assertDispatchable(Order $order): void
    {
        if ($order->group_pricing_batch_id === null && $this->managed($order->discountCode)) {
            throw ValidationException::withMessages(['status' => 'اعتمد دفعة الطلبات وثبّت أسعارها من صفحة أكواد الخصم قبل الشحن.']);
        }
    }

    /** Flat-price groups retain automatic dispatch, with their own shipment batch. */
    public function prepareDispatch(Order $order): void
    {
        if (! $order->isGroupOrder() || $order->group_pricing_batch_id !== null) return;

        $batchId = DB::transaction(function () use ($order) {
            $code = DiscountCode::lockForUpdate()->findOrFail($order->discount_code_id);
            $current = Order::lockForUpdate()->findOrFail($order->id);
            $this->assertDispatchable($current);

            return $current->group_pricing_batch_id ?? $this->approvePending($code);
        }, 3);
        $order->forceFill(['group_pricing_batch_id' => $batchId])->syncOriginalAttribute('group_pricing_batch_id');
    }

    // Caller holds the code row lock; all members are updated in the same transaction.
    public function reprice(DiscountCode $code): void
    {
        if (! $this->managed($code)) return;
        // Locking reads avoid using an older MySQL repeatable-read snapshot.
        $orders = $code->orders()->notCanceled()->orderBy('id')->lockForUpdate()->get();
        $discount = Plan::groupDiscountFor($orders->count(), $code->plan);
        $changes = $this->priceChanges($orders, $discount);
        foreach ($changes as $id => $change) {
            // Query update deliberately bypasses model hooks to avoid recursion.
            Order::whereKey($id)->update(['final_price_with_discount' => $change['after'],
                'customer_edit_version' => DB::raw('customer_edit_version + 1'), 'updated_at' => now()]);
        }
        if ($changes) $this->record($code, 'repriced', $orders->count(), $discount, $changes);
    }

    /** @param Collection<int, Order> $orders */
    public function priceChanges(Collection $orders, float $discount): array
    {
        $changes = [];
        foreach ($orders as $order) {
            if ($order->group_pricing_batch_id !== null || $order->hasEnteredShipping()) continue;
            $total = round(max(0, (float) $order->final_price - $discount), 2);
            if (abs($total - (float) $order->final_price_with_discount) < 0.001) continue;
            $changes[$order->id] = ['before' => (float) $order->final_price_with_discount, 'after' => $total];
        }

        return $changes;
    }

    public function close(DiscountCode $code, ?string $revision = null): void
    {
        DB::transaction(function () use ($code, $revision) {
            $code = DiscountCode::lockForUpdate()->findOrFail($code->id);
            abort_unless($code->is_group, 422, 'هذا الكود ليس جماعياً.');
            if ($revision !== null && ! hash_equals($this->revision($code), $revision)) {
                throw ValidationException::withMessages(['revision' => 'تغيّرت المجموعة منذ المراجعة. حدّث الصفحة وراجع الأسعار قبل الاعتماد.']);
            }
            $this->approvePending($code);
        }, 3);
    }

    public function adoptLegacyOrders(DiscountCode $code): void
    {
        DB::transaction(function () use ($code) {
            $code = DiscountCode::lockForUpdate()->findOrFail($code->id);
            $shipped = $code->orders()->withTrashed()->whereNull('group_pricing_batch_id')
                ->whereNot(fn ($orders) => $orders->notDispatched())->lockForUpdate()->get(['id', 'logestechs_order_id']);
            $count = $code->locked_order_count ?? $code->activeOrderCount();
            foreach ($shipped->groupBy('logestechs_order_id') as $shipment) {
                $batchId = $this->record($code, 'preserved', $count, (float) $code->locked_discount, []);
                Order::withTrashed()->whereKey($shipment->modelKeys())->update([
                    'group_pricing_batch_id' => $batchId,
                    'customer_edit_enabled' => false,
                    'customer_edit_version' => DB::raw('customer_edit_version + 1'),
                ]);
            }
            $this->reprice($code);
        }, 3);
    }

    public function revision(DiscountCode $code): string
    {
        return hash('sha256', json_encode([Plan::ladderTiers(), $code->plan?->discount_price,
            $code->orders()->notCanceled()->orderBy('id')->get([
                'id', 'final_price', 'final_price_with_discount', 'status', 'group_pricing_batch_id', 'logestechs_order_id', 'dispatched_at',
            ])->toArray()]));
    }

    private function approvePending(DiscountCode $code): int
    {
        $this->reprice($code);
        $pending = $code->orders()->notCanceled()->notDispatched()->whereNull('group_pricing_batch_id');
        $ids = $pending->lockForUpdate()->get(['id'])->modelKeys();
        abort_if($ids === [], 422, 'لا توجد طلبات تنتظر تثبيت الأسعار.');
        $count = $code->activeOrderCount();
        $batchId = $this->record($code, 'locked', $count, $code->effectiveDiscount($count)['value'], []);
        Order::whereKey($ids)->update([
            'group_pricing_batch_id' => $batchId,
            'customer_edit_enabled' => false,
            'customer_edit_version' => DB::raw('customer_edit_version + 1'),
        ]);

        return $batchId;
    }

    private function record(DiscountCode $code, string $action, int $count, float $discount, array $changes): int
    {
        return DB::table('group_pricing_events')->insertGetId(['discount_code_id' => $code->id,
            'user_id' => auth()->user() instanceof \App\Models\User ? auth()->id() : null, 'action' => $action, 'order_count' => $count,
            'discount' => $discount, 'changes' => json_encode($changes), 'created_at' => now()]);
    }
}
