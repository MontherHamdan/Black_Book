<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A web order and its made-to-order batches have no employee or sales commission.
        foreach (['workshop_orders', 'workshop_batches'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->unsignedBigInteger('created_by')->nullable()->change());
        }
        Schema::create('workshop_shipments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('discount_code_id')->index();
            $t->foreignId('approved_by')->constrained('users')->restrictOnDelete();
            $t->timestamp('approved_at');
            $t->unsignedInteger('active_count');
            $t->string('plan')->nullable();
            $t->unsignedBigInteger('discount_cents');
            $t->json('destination');
        });
        Schema::table('workshop_orders', function (Blueprint $t) {
            $t->string('email')->nullable();
            $t->string('student')->nullable();
            $t->json('gifts')->nullable();
            $t->json('destination')->nullable();
            $t->unsignedBigInteger('subtotal_cents')->nullable();
            $t->unsignedBigInteger('discount_cents')->default(0);
            $t->unsignedBigInteger('discount_code_id')->nullable();
            $t->string('coupon')->nullable();
            $t->boolean('is_group')->default(false);
            $t->foreignId('shipment_id')->nullable()->constrained('workshop_shipments')->restrictOnDelete();
            $t->index(['discount_code_id', 'shipment_id']);
            $t->string('logestechs_order_id', 80)->nullable()->index();
        });
        Schema::table('workshop_lines', function (Blueprint $t) {
            $t->unsignedBigInteger('unit_cents')->nullable();
            $t->json('images')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('workshop_orders')->whereNotNull('subtotal_cents')->exists()) {
            throw new RuntimeException('Cannot remove checkout data while priced workshop orders exist.');
        }
        Schema::table('workshop_lines', fn (Blueprint $t) => $t->dropColumn(['unit_cents', 'images']));
        Schema::table('workshop_orders', function (Blueprint $t) {
            $t->dropForeign(['shipment_id']);
            $t->dropIndex(['discount_code_id', 'shipment_id']);
            $t->dropIndex(['logestechs_order_id']);
            $t->dropColumn(['email', 'student', 'gifts', 'destination', 'subtotal_cents', 'discount_cents',
                'discount_code_id', 'coupon', 'is_group', 'shipment_id', 'logestechs_order_id']);
        });
        Schema::dropIfExists('workshop_shipments');
        foreach (['workshop_orders', 'workshop_batches'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->unsignedBigInteger('created_by')->nullable(false)->change());
        }
    }
};
