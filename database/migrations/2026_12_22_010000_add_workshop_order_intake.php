<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A parent groups one message, independently of discount codes and shipping batches.
        Schema::create('workshop_order_sets', function (Blueprint $table) {
            $table->id();
            $table->uuid('submission')->unique();
            $table->string('name');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('confirmed_at');
        });
        Schema::table('workshop_orders', function (Blueprint $table) {
            $table->foreignId('order_set_id')->nullable()->constrained('workshop_order_sets')->restrictOnDelete();
            $table->timestamp('member_confirmed_at')->nullable();
            $table->string('second_phone', 40)->nullable();
            $table->unsignedBigInteger('agreed_cents')->nullable();
            $table->unsignedBigInteger('deposit_cents')->nullable();
            $table->boolean('deposit_paid')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('workshop_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('order_set_id');
            $table->dropColumn(['member_confirmed_at', 'second_phone', 'agreed_cents', 'deposit_cents', 'deposit_paid']);
        });
        Schema::dropIfExists('workshop_order_sets');
    }
};
