<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workshop_lines', function (Blueprint $table) {
            $table->json('configuration')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('workshop_lines', fn (Blueprint $table) => $table->dropColumn('configuration'));
    }
};
