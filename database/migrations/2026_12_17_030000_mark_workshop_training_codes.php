<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A renamed training code must still never generate a live workshop shipment.
        Schema::table('discount_codes', fn (Blueprint $table) => $table->boolean('is_workshop_demo')->default(false));
    }

    public function down(): void
    {
        Schema::table('discount_codes', fn (Blueprint $table) => $table->dropColumn('is_workshop_demo'));
    }
};
