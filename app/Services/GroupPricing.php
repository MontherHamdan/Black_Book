<?php

namespace App\Services;

use App\Models\DiscountCode;
use App\Models\Order;
use App\Models\Plan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GroupPricing
{
    // Ladder-priced groups reprice as members change and must be closed before shipping. Until any
    // plan has a range, open groups keep their plan's flat discount, as they did before ranges.
    public function managed(?DiscountCode $code): bool
    {
        return $code && $code->is_group && ($code->group_locked_at || Plan::hasRanges());
    }

    /**
     * Applies a plan change and reprices every open group in one transaction. Locks group codes
     * before plans: the same order checkout uses, so the two cannot deadlock.
     */
    public function changeLadder(callable $change): void
    {
        DB::transaction(function () use ($change) {
            $codes = DiscountCode::where('is_group', true)->whereNull('group_locked_at')->orderBy('id')->lockForUpdate()->get();
            $change();
            foreach ($codes as $code) $this->reprice($code);
        }, 3);
    }

    public function assertOpen(DiscountCode $code): void
    {
        if ($code->group_locked_at) {
            throw ValidationException::withMessages(['discount_code_id' => 'تم إقفال المجموعة وتثبيت أسعارها. استخدم كود مجموعة جديدة.']);
        }
    }

    public function assertDispatchable(Order $order): void
    {
        $code = $order->discount_code_id ? DiscountCode::find($order->discount_code_id) : null;
        if ($this->managed($code) && ! $code->group_locked_at) {
            throw ValidationException::withMessages(['status' => 'اعتمد المجموعة وثبّت أسعارها من صفحة أكواد الخصم قبل الشحن.']);
        }
    }

    // Caller holds the code row lock; all members are updated in the same transaction.
    public function reprice(DiscountCode $code): void
    {
        if (! $this->managed($code) || $code->group_locked_at) return;
        // Locking reads avoid using an older MySQL repeatable-read snapshot.
        $orders = $code->orders()->notCanceled()->orderBy('id')->lockForUpdate()->get();
        $discount = Plan::groupDiscountFor($orders->count(), $code->plan);
        $changes = [];
        foreach ($orders as $order) {
            $total = round(max(0, (float) $order->final_price - $discount), 2);
            if (abs($total - (float) $order->final_price_with_discount) < 0.001) continue;
            $changes[$order->id] = ['before' => (float) $order->final_price_with_discount, 'after' => $total];
            // Query update deliberately bypasses model hooks to avoid recursion.
            Order::whereKey($order->id)->update(['final_price_with_discount' => $total,
                'customer_edit_version' => DB::raw('customer_edit_version + 1'), 'updated_at' => now()]);
        }
        if ($changes) $this->record($code, 'repriced', $orders->count(), $discount, $changes);
    }

    public function close(DiscountCode $code, ?string $revision = null): void
    {
        DB::transaction(function () use ($code, $revision) {
            $code = DiscountCode::lockForUpdate()->findOrFail($code->id);
            abort_unless($code->is_group, 422, 'هذا الكود ليس جماعياً.');
            if ($code->group_locked_at) return;
            if ($revision !== null && ! hash_equals($this->revision($code), $revision)) {
                throw ValidationException::withMessages(['revision' => 'تغيّرت المجموعة منذ المراجعة. حدّث الصفحة وراجع الأسعار قبل الاعتماد.']);
            }
            $this->reprice($code);
            $count = $code->orders()->notCanceled()->count();
            abort_unless($count > 0, 422, 'لا يمكن اعتماد مجموعة فارغة.');
            $discount = $code->effectiveDiscount()['value'];
            $code->forceFill(['group_locked_at' => now(), 'locked_order_count' => $count, 'locked_discount' => $discount])->save();
            $code->orders()->update(['customer_edit_enabled' => false,
                'customer_edit_version' => DB::raw('customer_edit_version + 1')]);
            $this->record($code, 'locked', $count, $discount, []);
        }, 3);
    }

    public function revision(DiscountCode $code): string
    {
        return hash('sha256', json_encode([Plan::ladderTiers(), $code->plan?->discount_price, $code->group_locked_at,
            $code->orders()->notCanceled()->orderBy('id')->get(['id', 'final_price', 'final_price_with_discount', 'status'])->toArray()]));
    }

    private function record(DiscountCode $code, string $action, int $count, float $discount, array $changes): void
    {
        DB::table('group_pricing_events')->insert(['discount_code_id' => $code->id,
            'user_id' => auth()->user() instanceof \App\Models\User ? auth()->id() : null, 'action' => $action, 'order_count' => $count,
            'discount' => $discount, 'changes' => json_encode($changes), 'created_at' => now()]);
    }
}
