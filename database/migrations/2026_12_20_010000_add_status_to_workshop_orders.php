<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workshop_orders', function (Blueprint $table) {
            $table->string('status', 32)->default('new_order')->index();
        });

        DB::table('workshop_orders')->whereNotNull('dispatched_at')->update(['status' => 'out_for_delivery']);
        DB::table('workshop_orders')->whereNull('dispatched_at')
            ->whereIn('id', DB::table('workshop_lines as l')->join('workshop_units as u', 'u.line_id', 'l.id')
                ->whereNull('u.withdrawal_id')->select('l.order_id'))
            ->update(['status' => 'preparing']);
    }

    public function down(): void
    {
        Schema::table('workshop_orders', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropColumn('status');
        });
    }
};
