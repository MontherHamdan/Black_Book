<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Preserve the catalog's visible order, including ties and unranked products.
        DB::transaction(function () {
            $products = DB::table('products')->orderByRaw('order_display IS NULL')
                ->orderBy('order_display')->orderBy('id')->lockForUpdate()->get(['id', 'order_display']);
            foreach ($products as $index => $product) {
                if ((int) $product->order_display !== $index + 1) {
                    DB::table('products')->where('id', $product->id)->update(['order_display' => $index + 1]);
                }
            }
        });

        Schema::table('products', function (Blueprint $table) {
            $table->unique('order_display');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropUnique(['order_display']);
        });
    }
};
