<?php

namespace App\Services\InventorySashes;

use App\Models\Customer;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class CustomerWearOrders
{
    public function ownedBy(Customer $customer): Builder
    {
        return DB::table('workshop_orders')->where('customer_id', $customer->id)->whereNull('created_by');
    }

    /** Return only customer-facing fields. Production notes and file paths stay in the workshop. */
    public function summaries(Customer $customer, Collection $ids, bool $withDetails = false): Collection
    {
        if ($ids->isEmpty()) {
            return collect();
        }
        $orders = $this->ownedBy($customer)->whereIn('id', $ids)->get();
        if ($orders->isEmpty()) {
            return collect();
        }
        $items = DB::table('workshop_lines as l')->join('products as p', 'p.id', '=', 'l.product_id')
            ->whereIn('l.order_id', $orders->pluck('id'))->orderBy('l.id')
            ->get(['l.order_id', 'p.name', 'l.quantity', 'l.unit_cents'])->groupBy('order_id');
        $groups = $this->groupPricing($orders->where('is_group', true));

        return $orders->mapWithKeys(function ($order) use ($items, $groups, $withDetails) {
            $lines = $items->get($order->id, collect());
            $summary = [
                'id' => $order->id, 'kind' => 'wear', 'ref' => 'wear-'.$order->id,
                'status' => $order->status, 'created_at' => Carbon::parse($order->created_at)->toIso8601String(),
                'product' => $lines->pluck('name')->unique()->join(' + ') ?: 'ملابس التخرّج',
                'total' => WorkshopPayment::total($order) / 100, 'group_pricing' => $groups->get($order->id),
                'customer_edit_enabled' => false,
            ];
            if ($withDetails) {
                $destination = json_decode($order->destination ?? '{}', true);
                $summary['details'] = [
                    'delivery_target' => $order->is_group ? 'group' : ($destination['target'] ?? null),
                    // A group destination can contain the coordinator's personal address and phone.
                    'address' => $order->is_group ? null : $order->address,
                    'delivery_number_one' => $order->is_group ? null : $order->phone,
                    'items' => $lines->map(fn ($line) => [
                        'name' => $line->name, 'quantity' => $line->quantity,
                        'total' => $line->quantity * $line->unit_cents / 100,
                    ])->values(),
                    'gifts' => collect(json_decode($order->gifts ?? '[]', true))->pluck('name')->filter()->values(),
                    'discount' => $order->discount_cents / 100,
                ];
            }

            return [$order->id => $summary];
        });
    }

    private function groupPricing(Collection $orders): Collection
    {
        if ($orders->isEmpty()) {
            return collect();
        }
        $codes = $orders->pluck('discount_code_id');
        $names = DB::table('discount_codes')->whereIn('id', $codes)->pluck('code_name', 'id');
        $counts = DB::table('workshop_orders')->whereIn('discount_code_id', $codes)->where('is_group', true)
            ->groupBy('discount_code_id')->selectRaw('discount_code_id, count(*) as members')->pluck('members', 'discount_code_id');
        $approved = DB::table('workshop_shipments')->whereIn('id', $orders->pluck('shipment_id'))->get()->keyBy('id');

        return $orders->mapWithKeys(function ($order) use ($names, $counts, $approved) {
            $shipment = $approved->get($order->shipment_id);

            return [$order->id => [
                'code_name' => $names->get($order->discount_code_id) ?: 'مجموعة ملابس التخرّج',
                'locked' => (bool) $order->shipment_id,
                'order_count' => $shipment->active_count ?? $counts->get($order->discount_code_id),
                'discount' => $order->discount_cents / 100,
                'payable_total' => WorkshopPayment::total($order) / 100,
            ]];
        });
    }
}
