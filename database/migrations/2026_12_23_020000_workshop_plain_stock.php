<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The original batch continues to identify the cut and its cost history.
        Schema::create('workshop_blank_profiles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained('products');
            $t->char('variant', 64)->unique();
            $t->string('label', 1400);
            $t->json('options');
            $t->json('completed');
            $t->unsignedInteger('depth');
        });
        Schema::table('workshop_units', function (Blueprint $t) {
            $t->boolean('stock_pick')->default(false);
            $t->foreignId('blank_id')->nullable()->constrained('workshop_blank_profiles');
        });

        // Existing seasonal runs were only available for sashes, after sewing.
        foreach (DB::table('workshop_sewing_runs')->orderBy('id')->lazyById() as $run) {
            $step = json_decode($run->sewing_step, true, flags: JSON_THROW_ON_ERROR);
            $completed = [(int) $step['stage_id']];
            $options = json_decode($run->options, true, flags: JSON_THROW_ON_ERROR);
            $options = array_map('strval', $options);
            ksort($options);
            $variant = hash('sha256', json_encode([$run->product_id, $completed, $options], JSON_THROW_ON_ERROR));
            DB::table('workshop_blank_profiles')->updateOrInsert(['variant' => $variant], [
                'product_id' => $run->product_id, 'label' => $run->label.' · بعد الخياطة',
                'options' => $run->options, 'completed' => json_encode($completed), 'depth' => 1,
            ]);
            DB::table('workshop_units')->where('sewing_run_id', $run->id)->whereNull('line_id')
                ->update(['blank_id' => DB::table('workshop_blank_profiles')->where('variant', $variant)->value('id')]);
        }
    }

    public function down(): void
    {
        if (DB::table('workshop_units')->whereNotNull('blank_id')
            ->where(fn ($q) => $q->whereNotNull('line_id')->orWhereNull('sewing_run_id'))->exists()) {
            throw new RuntimeException('توجد قطع مرتبطة بأرصدة مراحل الإنتاج.');
        }
        Schema::table('workshop_units', fn (Blueprint $t) => $t->dropConstrainedForeignId('blank_id'));
        Schema::table('workshop_units', fn (Blueprint $t) => $t->dropColumn('stock_pick'));
        Schema::dropIfExists('workshop_blank_profiles');
    }
};
