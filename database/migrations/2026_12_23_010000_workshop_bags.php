<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workshop_bags', function (Blueprint $t) {
            $t->id();
            $t->char('token', 20)->unique();
            $t->foreignId('from_stage')->constrained('production_stages');
            $t->foreignId('to_stage')->constrained('production_stages');
            $t->foreignId('created_by')->constrained('users');
            $t->timestamp('created_at');
            $t->foreignId('received_by')->nullable()->constrained('users');
            $t->timestamp('received_at')->nullable();
        });
        Schema::create('workshop_bag_lines', function (Blueprint $t) {
            $t->foreignId('bag_id')->constrained('workshop_bags');
            $t->foreignId('line_id')->constrained('workshop_lines');
            $t->unsignedInteger('quantity');
            $t->primary(['bag_id', 'line_id']);
        });
        Schema::create('workshop_sewing_runs', function (Blueprint $t) {
            $t->id();
            $t->uuid('submission')->unique();
            $t->foreignId('product_id')->constrained('products');
            $t->foreignId('created_by')->constrained('users');
            $t->timestamp('created_at');
            $t->string('label', 1400);
            $t->char('variant', 64)->index();
            $t->json('options');
            $t->json('sewing_step');
            $t->unsignedInteger('quantity');
        });
        Schema::table('workshop_lines', function (Blueprint $t) {
            // Null retains the original batch route for work already in progress.
            $t->json('work_route')->nullable();
        });
        Schema::table('workshop_batches', fn (Blueprint $t) => $t->string('origin', 20)->nullable());
        Schema::table('workshop_units', function (Blueprint $t) {
            $t->boolean('self_service')->default(false);
            $t->foreignId('bag_id')->nullable()->constrained('workshop_bags');
            $t->foreignId('sewing_run_id')->nullable()->constrained('workshop_sewing_runs');
            $t->index(['self_service', 'stage_id', 'worker_id'], 'workshop_queue');
        });
    }

    public function down(): void
    {
        if (DB::table('workshop_lines')->whereNotNull('work_route')->exists()
            || DB::table('workshop_batches')->whereNotNull('origin')->exists()
            || DB::table('workshop_sewing_runs')->exists()) {
            throw new RuntimeException('توجد حركات إنتاج مرتبطة بمسار الأكياس.');
        }
        Schema::table('workshop_units', function (Blueprint $t) {
            $t->dropIndex('workshop_queue');
            $t->dropConstrainedForeignId('bag_id');
            $t->dropConstrainedForeignId('sewing_run_id');
            $t->dropColumn('self_service');
        });
        Schema::table('workshop_batches', fn (Blueprint $t) => $t->dropColumn('origin'));
        Schema::table('workshop_lines', fn (Blueprint $t) => $t->dropColumn('work_route'));
        Schema::dropIfExists('workshop_sewing_runs');
        Schema::dropIfExists('workshop_bag_lines');
        Schema::dropIfExists('workshop_bags');
    }
};
