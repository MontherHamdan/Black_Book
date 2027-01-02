<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $caps = DB::table('products')->where('wear_kind', 'cap')->orderBy('id')->lockForUpdate()->pluck('id');
            $cut = DB::table('production_stages')->where('code', 'DEMO-CUT')->value('id');
            foreach ($caps as $cap) {
                $steps = DB::table('product_stages')->where('product_id', $cap);
                $ids = (clone $steps)->join('production_stages as s', 's.id', 'product_stages.stage_id')
                    ->orderBy('position')->pluck('stage_id', 's.code');
                // Both versions of the original recipe exist, with and without an initial cut.
                $expected = ['DEMO-SEW', 'DEMO-PLAN', 'DEMO-EMBROIDERY'];
                if ($ids->has('DEMO-CUT')) {
                    array_unshift($expected, 'DEMO-CUT');
                }
                if ($ids->has('DEMO-PACK')) {
                    $expected[] = 'DEMO-PACK';
                }
                if (! $cut || $ids->keys()->all() !== $expected) {
                    continue;
                }

                // Remove only the cap's packing step. Preserve materials and settings on
                // the retained steps, and leave existing batch and order snapshots intact.
                if ($ids->has('DEMO-PACK')) {
                    (clone $steps)->where('stage_id', $ids['DEMO-PACK'])->delete();
                }
                (clone $steps)->increment('position', 4);
                foreach ([$cut, $ids['DEMO-PLAN'], $ids['DEMO-EMBROIDERY'], $ids['DEMO-SEW']] as $i => $stage) {
                    DB::table('product_stages')->updateOrInsert(
                        ['product_id' => $cap, 'stage_id' => $stage], ['position' => $i + 1]
                    );
                }
            }
        });
    }

    public function down(): void
    {
        // The editable catalog may have changed again since the upgrade.
    }
};
