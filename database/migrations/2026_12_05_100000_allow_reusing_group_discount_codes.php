<?php

use App\Models\DiscountCode;
use App\Services\GroupPricing;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('orders', 'group_pricing_batch_id')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->unsignedBigInteger('group_pricing_batch_id')->nullable();
                $table->index(['discount_code_id', 'group_pricing_batch_id'], 'orders_discount_shipment_batch_index');
            });
        }

        $pricing = app(GroupPricing::class);
        DiscountCode::where('is_group', true)->eachById(fn (DiscountCode $code) => $pricing->adoptLegacyOrders($code));
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex('orders_discount_shipment_batch_index');
            $table->dropColumn('group_pricing_batch_id');
        });
    }
};
