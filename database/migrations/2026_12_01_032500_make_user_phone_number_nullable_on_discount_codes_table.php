<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('discount_codes', function (Blueprint $table) {
            $table->string('user_phone_number')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('discount_codes')
            ->whereNull('user_phone_number')
            ->update(['user_phone_number' => '']);

        Schema::table('discount_codes', function (Blueprint $table) {
            $table->string('user_phone_number')->nullable(false)->change();
        });
    }
};
