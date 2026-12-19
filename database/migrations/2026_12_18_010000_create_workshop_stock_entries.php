<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workshop_stock_entries', function (Blueprint $table) {
            $table->id();
            $table->uuid('submission')->unique();
            $table->string('kind', 16);
            $table->char('variant', 64);
            $table->string('label', 1000);
            $table->foreignId('location_id')->constrained('workshop_locations')->restrictOnDelete();
            $table->foreignId('batch_id')->nullable()->unique()->constrained('workshop_batches')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('before_qty');
            $table->integer('delta');
            $table->unsignedInteger('allocated')->default(0);
            $table->string('note', 500)->nullable();
            $table->timestamp('created_at');
            $table->index(['variant', 'location_id']);
        });
        Schema::table('workshop_units', function (Blueprint $table) {
            $table->foreignId('withdrawal_id')->nullable()->constrained('workshop_stock_entries')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('workshop_stock_entries')->exists()) {
            throw new RuntimeException('لا يمكن حذف سجل الجرد مع وجود حركات مسجّلة.');
        }
        Schema::table('workshop_units', fn (Blueprint $table) => $table->dropConstrainedForeignId('withdrawal_id'));
        Schema::dropIfExists('workshop_stock_entries');
    }
};
