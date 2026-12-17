<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workshop_waybill_cancellations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('reference_order_id')->constrained('workshop_orders')->restrictOnDelete();
            $t->string('waybill', 80)->unique();
            $t->foreignId('canceled_by')->constrained('users')->restrictOnDelete();
            $t->timestamp('canceled_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workshop_waybill_cancellations');
    }
};
