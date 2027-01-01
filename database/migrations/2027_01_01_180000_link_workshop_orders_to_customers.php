<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workshop_orders', function (Blueprint $table) {
            $table->foreignId('customer_id')->nullable()->constrained('customers')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('workshop_orders', fn (Blueprint $table) => $table->dropConstrainedForeignId('customer_id'));
    }
};
