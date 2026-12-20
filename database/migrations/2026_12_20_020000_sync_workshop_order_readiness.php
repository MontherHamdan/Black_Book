<?php

use App\Services\InventorySashes\WorkshopOrderStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('workshop_orders')->whereNull('dispatched_at')->whereIn('status', ['new_order', 'preparing'])
            ->select('id')->chunkById(250, function ($orders) {
                DB::transaction(fn () => WorkshopOrderStatus::sync($orders->pluck('id')->all()), 3);
            });
    }

    public function down(): void
    {
        DB::table('workshop_orders')->whereNull('dispatched_at')->whereIn('status', ['collect', 'dispatch'])
            ->update(['status' => 'preparing']);
    }
};
