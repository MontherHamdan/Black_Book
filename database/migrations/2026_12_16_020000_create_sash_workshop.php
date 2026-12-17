<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('production_stages', function (Blueprint $t) {
            $t->boolean('per_order')->default(false);
        });
        DB::table('production_stages')->whereIn('code', ['DEMO-PLAN', 'DEMO-EMBROIDERY', 'DEMO-PACK'])->update(['per_order' => true]);

        Schema::create('workshop_conditions', function (Blueprint $t) {
            $t->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $t->foreignId('stage_id')->constrained('production_stages')->cascadeOnDelete();
            $t->foreignId('group_id')->constrained('product_option_groups')->cascadeOnDelete();
            $t->foreignId('option_id')->constrained('product_option_values')->cascadeOnDelete();
            $t->primary(['product_id', 'stage_id']);
        });
        Schema::create('workshop_staff', function (Blueprint $t) {
            $t->foreignId('user_id')->primary()->constrained('users')->restrictOnDelete();
            $t->boolean('active')->default(true);
            $t->boolean('supervise')->default(false);
            $t->boolean('sales')->default(false);
            $t->boolean('follow')->default(false);
            $t->boolean('collect')->default(false);
            $t->boolean('dispatch')->default(false);
            $t->string('pay_type', 16);
            $t->unsignedBigInteger('order_fils')->default(0);
        });
        Schema::create('workshop_salaries', function (Blueprint $t) {
            $t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->date('effective_month');
            $t->unsignedBigInteger('salary_fils');
            $t->primary(['user_id', 'effective_month']);
        });
        Schema::create('workshop_rates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $t->foreignId('stage_id')->constrained('production_stages')->cascadeOnDelete();
            // 0 is the default rate for this product and stage. Other IDs belong to product_option_values.
            $t->unsignedBigInteger('option_id')->default(0);
            $t->unsignedBigInteger('rate_fils');
            $t->unique(['user_id', 'product_id', 'stage_id', 'option_id'], 'workshop_rate_key');
        });

        Schema::create('workshop_orders', function (Blueprint $t) {
            $t->id();
            $t->uuid('submission')->unique();
            $t->string('customer');
            $t->string('phone', 40);
            $t->string('address', 500);
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->unsignedBigInteger('commission_fils');
            $t->timestamp('created_at');
            $t->foreignId('dispatched_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('dispatched_at')->nullable();
            $t->index(['created_by', 'created_at']);
        });
        Schema::create('workshop_locations', function (Blueprint $t) {
            $t->id();
            $t->string('stand', 80);
            $t->string('shelf', 80)->default('');
            $t->string('kind', 16);
            $t->foreignId('order_id')->nullable()->constrained('workshop_orders')->restrictOnDelete();
            $t->unique(['stand', 'shelf']);
        });

        foreach (['workshop_lines', 'workshop_batches'] as $table) {
            Schema::create($table, function (Blueprint $t) use ($table) {
                $t->id();
                $t->foreignId('product_id')->constrained('products')->restrictOnDelete();
                $t->char('variant', 64)->index();
                $t->string('label', 1000);
                $t->json('options');
                $t->unsignedInteger('quantity');
                if ($table === 'workshop_lines') {
                    $t->foreignId('order_id')->constrained('workshop_orders')->restrictOnDelete();
                    $t->text('details')->nullable();
                    $t->string('attachment')->nullable();
                } else {
                    $t->uuid('submission')->unique();
                    $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
                    $t->timestamp('created_at');
                    $t->json('recipe');
                    $t->unsignedInteger('stock_steps');
                }
            });
        }
        Schema::create('workshop_reports', function (Blueprint $t) {
            $t->id();
            $t->uuid('submission')->unique();
            $t->foreignId('batch_id')->constrained('workshop_batches')->restrictOnDelete();
            $t->foreignId('stage_id')->constrained('production_stages')->restrictOnDelete();
            $t->foreignId('worker_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('reported_by')->constrained('users')->restrictOnDelete();
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->foreignId('location_id')->constrained('workshop_locations')->restrictOnDelete();
            $t->unsignedInteger('quantity');
            $t->json('unit_ids');
            $t->string('status', 16)->default('pending');
            $t->timestamp('created_at');
            $t->timestamp('reviewed_at')->nullable();
            $t->unsignedBigInteger('rate_fils')->nullable();
            $t->unsignedBigInteger('commission_fils')->nullable();
            $t->json('materials')->nullable();
            $t->index(['worker_id', 'status', 'reviewed_at']);
        });
        Schema::create('workshop_help', function (Blueprint $t) {
            $t->id();
            $t->foreignId('worker_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('batch_id')->constrained('workshop_batches')->restrictOnDelete();
            $t->foreignId('stage_id')->constrained('production_stages')->restrictOnDelete();
            $t->foreignId('line_id')->nullable()->constrained('workshop_lines')->restrictOnDelete();
            $t->json('unit_ids');
            $t->text('question');
            $t->text('answer')->nullable();
            $t->foreignId('answered_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('created_at');
            $t->timestamp('answered_at')->nullable();
        });
        Schema::create('workshop_units', function (Blueprint $t) {
            $t->id();
            $t->foreignId('batch_id')->constrained('workshop_batches')->restrictOnDelete();
            $t->foreignId('line_id')->nullable()->constrained('workshop_lines')->restrictOnDelete();
            $t->unsignedInteger('step')->default(0);
            $t->foreignId('stage_id')->nullable()->constrained('production_stages')->restrictOnDelete();
            $t->foreignId('worker_id')->nullable()->constrained('users')->restrictOnDelete();
            $t->foreignId('location_id')->nullable()->constrained('workshop_locations')->restrictOnDelete();
            $t->foreignId('report_id')->nullable()->constrained('workshop_reports')->restrictOnDelete();
            $t->foreignId('help_id')->nullable()->constrained('workshop_help')->restrictOnDelete();
            $t->foreignId('picked_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('picked_at')->nullable();
            $t->index(['stage_id', 'worker_id']);
            $t->index(['batch_id', 'line_id', 'step']);
        });
    }

    public function down(): void
    {
        foreach (['units', 'help', 'reports', 'batches', 'lines', 'locations', 'orders', 'rates', 'salaries', 'staff', 'conditions'] as $name) {
            Schema::dropIfExists('workshop_'.$name);
        }
        Schema::table('production_stages', fn (Blueprint $t) => $t->dropColumn('per_order'));
    }
};
