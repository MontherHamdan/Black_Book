<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Null keeps the existing rule for recipes saved before this setting existed.
        Schema::table('product_stages', fn (Blueprint $table) => $table->boolean('stock_after')->nullable());
    }

    public function down(): void
    {
        Schema::table('product_stages', fn (Blueprint $table) => $table->dropColumn('stock_after'));
    }
};
