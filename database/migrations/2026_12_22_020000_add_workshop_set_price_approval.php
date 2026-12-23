<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workshop_order_sets', function (Blueprint $table) {
            $table->unsignedBigInteger('approved_total_cents')->nullable();
            $table->json('confirmed_prices')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('workshop_order_sets', function (Blueprint $table) {
            $table->dropColumn(['approved_total_cents', 'confirmed_prices']);
        });
    }
};
