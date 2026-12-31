<?php

namespace App\Services\InventorySashes;

use App\Models\Order;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Read-only exclusions for dashboard aggregates, including the workshop training fixtures. */
final class DashboardScope
{
    public readonly array $trainingStaff;

    private array $trainingCodes;

    public function __construct()
    {
        $this->trainingStaff = DB::table('users')->where('email', 'like', '%@workshop.test')->pluck('id')->all();
        $this->trainingCodes = Schema::hasColumn('discount_codes', 'is_workshop_demo')
            ? DB::table('discount_codes')->where('is_workshop_demo', true)->pluck('id')->all() : [];
    }

    public function orders(): Builder
    {
        return DB::table('workshop_orders as o')->whereNotIn('o.id', $this->excluded());
    }

    private function excluded(bool $closed = false): Builder
    {
        return DB::table('workshop_orders as excluded')->select('excluded.id')
            ->where('excluded.email', 'like', '%@workshop.test')
            ->orWhereIntegerInRaw('excluded.created_by', $this->trainingStaff)
            ->orWhereIntegerInRaw('excluded.discount_code_id', $this->trainingCodes)
            ->when($closed, fn ($q) => $q->orWhereIn('excluded.status', [
                Order::STATUS_CANCELED, Order::STATUS_CANCELED_AFTER_DESIGN, Order::STATUS_RETURNED, Order::STATUS_RECEIVED,
            ]));
    }

    public function demand(Builder $query): Builder
    {
        return $query->whereNotIn('o.id', $this->excluded(true));
    }

    public function batches(Builder $query, string $column): Builder
    {
        if ($this->trainingStaff) {
            $query->whereNotIn($column, DB::table('workshop_batches')->select('id')
                ->whereIntegerInRaw('created_by', $this->trainingStaff));
        }

        return $query;
    }

    public function units(Builder $query): Builder
    {
        return $this->batches($query, 'u.batch_id')
            ->where(fn ($q) => $q->whereNull('u.line_id')->orWhereNotIn('u.line_id',
                DB::table('workshop_lines')->select('id')->whereIn('order_id', $this->excluded(true))));
    }
}
