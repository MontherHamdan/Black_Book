<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workshop_order_assignments', function (Blueprint $table) {
            $table->foreignId('order_id')->constrained('workshop_orders')->cascadeOnDelete();
            $table->foreignId('stage_id');
            $table->foreignId('worker_id');
            $table->primary(['order_id', 'stage_id']);
            $table->foreign(['stage_id', 'worker_id'])->references(['stage_id', 'user_id'])
                ->on('stage_users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workshop_order_assignments');
    }
};
