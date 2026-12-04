<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('plans', fn (Blueprint $table) => $table->json('tiers')->nullable());
        DB::table('plans')->orderBy('id')->each(function ($plan) {
            DB::table('plans')->where('id', $plan->id)->update(['tiers' => json_encode([
                ['min_orders' => 1, 'max_orders' => null, 'discount' => (float) $plan->discount_price],
            ])]);
        });
        Schema::table('discount_codes', function (Blueprint $table) {
            $table->timestamp('group_locked_at')->nullable();
            $table->unsignedInteger('locked_order_count')->nullable();
            $table->decimal('locked_discount', 10, 2)->nullable();
        });
        // Never retroactively reprice orders accepted before this feature.
        DB::table('discount_codes')->where('is_group', true)->orderBy('id')->each(function ($code) {
            $count = DB::table('orders')->where('discount_code_id', $code->id)->whereNull('deleted_at')
                ->where(fn ($query) => $query->whereNull('status')->orWhereNotIn('status', ['Canceled', 'canceled', 'Cancelled', 'cancelled']))->count();
            DB::table('discount_codes')->where('id', $code->id)->update(['group_locked_at' => now(), 'locked_order_count' => $count]);
        });
        DB::table('orders')->whereIn('discount_code_id', DB::table('discount_codes')->where('is_group', true)->select('id'))
            ->update(['customer_edit_enabled' => false]);
        Schema::create('group_pricing_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('discount_code_id')->index();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('action');
            $table->unsignedInteger('order_count');
            $table->decimal('discount', 10, 2);
            $table->json('changes');
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('group_pricing_events');
        Schema::table('discount_codes', fn (Blueprint $table) => $table->dropColumn(['group_locked_at', 'locked_order_count', 'locked_discount']));
        Schema::table('plans', fn (Blueprint $table) => $table->dropColumn('tiers'));
    }
};
