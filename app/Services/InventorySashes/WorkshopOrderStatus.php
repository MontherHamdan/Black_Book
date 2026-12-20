<?php

namespace App\Services\InventorySashes;

use App\Models\Order;
use App\Support\OrderStatuses;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class WorkshopOrderStatus
{
    public const COLLECT = 'collect';
    public const DISPATCH = 'dispatch';

    public static function options(): array
    {
        return [
            self::DISPATCH => ['label' => __('workshop.progress.dispatch')],
            Order::STATUS_OUT_FOR_DELIVERY => ['label' => __('workshop.progress.sent')],
            self::COLLECT => ['label' => __('workshop.progress.collect')],
            Order::STATUS_PREPARING => OrderStatuses::ALL[Order::STATUS_PREPARING],
        ] + OrderStatuses::ALL;
    }

    /** A manual status change never picks units or confirms a shipment. */
    public static function manual(array $permissions): array
    {
        return $permissions['collect'] ? self::options() : OrderStatuses::manual();
    }

    /** Keep unallocated lines in the count. Surplus units on one line cannot cover a different product. */
    private static function lines(): Builder
    {
        return DB::table('workshop_lines as l')
            ->leftJoin('workshop_units as u', fn ($join) => $join->on('u.line_id', 'l.id')->whereNull('u.withdrawal_id'))
            ->groupBy('l.order_id', 'l.id', 'l.quantity')
            ->selectRaw('l.order_id, l.quantity, COUNT(u.id) AS allocated,
                COUNT(CASE WHEN u.stage_id IS NULL THEN u.id END) AS ready,
                COUNT(CASE WHEN u.stage_id IS NULL THEN u.picked_at END) AS picked');
    }

    public static function totals(): Builder
    {
        return DB::query()->fromSub(self::lines(), 'pieces')->groupBy('order_id')
            ->selectRaw('order_id, SUM(quantity) AS quantity, SUM(ready) AS ready, SUM(picked) AS picked,
                MIN(CASE WHEN ready = quantity THEN 1 ELSE 0 END) AS all_ready,
                MIN(CASE WHEN picked = quantity THEN 1 ELSE 0 END) AS all_picked');
    }

    /** Called in the same transaction as allocation, production, edits or collection. */
    public static function sync(array $ids): void
    {
        if (! $ids) {
            return;
        }

        // Leave manual holds and delivery outcomes untouched. Lock in order across multi-order batches.
        $current = DB::table('workshop_orders')->whereIntegerInRaw('id', $ids)->whereNull('dispatched_at')
            ->whereIn('status', [Order::STATUS_NEW_ORDER, Order::STATUS_PREPARING, Order::STATUS_PENDING,
                Order::STATUS_COMPLETED, Order::STATUS_PRINTED, self::COLLECT, self::DISPATCH])
            ->orderBy('id')->lockForUpdate()->pluck('status', 'id');
        if ($current->isEmpty()) {
            return;
        }

        // A locking read also sees pieces completed by another transaction while waiting for the order.
        $lines = self::lines()->whereIntegerInRaw('l.order_id', $current->keys()->all())->lockForUpdate()->get();
        $updates = [];
        foreach ($lines->groupBy('order_id') as $id => $items) {
            $status = match (true) {
                $items->every(fn ($line) => $line->picked === $line->quantity) => self::DISPATCH,
                $items->every(fn ($line) => $line->ready === $line->quantity) => self::COLLECT,
                in_array($current[$id], [self::COLLECT, self::DISPATCH], true) => Order::STATUS_PREPARING,
                $current[$id] === Order::STATUS_NEW_ORDER && $items->sum('allocated') > 0 => Order::STATUS_PREPARING,
                default => $current[$id],
            };
            if ($status !== $current[$id]) {
                $updates[$status][] = $id;
            }
        }
        foreach ($updates as $status => $orders) {
            DB::table('workshop_orders')->whereIntegerInRaw('id', $orders)->update(['status' => $status]);
        }
    }
}
