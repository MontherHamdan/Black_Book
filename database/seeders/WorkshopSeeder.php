<?php

namespace Database\Seeders;

use App\Models\InventorySashes\Product;
use App\Models\InventorySashes\ProductionStage;
use App\Services\InventorySashes\ProductRecipe;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class WorkshopSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            if (! DB::table('workshop_locations')->exists()) {
                $places = [['stand' => 'السادة', 'shelf' => '', 'kind' => 'plain']];
                foreach (mb_str_split('أبتثجحخدذرزسشصضطظعغفقكلمنهوي') as $letter) {
                    $places[] = ['stand' => 'المطرّز', 'shelf' => $letter, 'kind' => 'embroidered'];
                }
                DB::table('workshop_locations')->insert($places);
            }

            $stages = ProductionStage::whereIn('code', ['DEMO-CUT', 'DEMO-SEW', 'DEMO-EMBROIDERY', 'DEMO-PACK'])->pluck('id', 'code');
            if ($stages->count() !== 4) {
                return;
            }
            $plan = ProductionStage::firstOrCreate(['code' => 'DEMO-PLAN'], ['name_ar' => 'التخطيط (تجريبي)']);
            if ($plan->wasRecentlyCreated) {
                DB::table('production_stages')->where('id', $plan->id)->update(['per_order' => true]);
            }
            // Only extend unmodified demo stage sequences, preserving the existing materials.
            foreach (Product::whereIn('demo_key', ['sash', 'american_sash', 'cap'])->lockForUpdate()->get() as $product) {
                $recipe = ProductRecipe::read($product);
                $cap = $product->demo_key === 'cap';
                $expected = $cap ? [$stages['DEMO-SEW'], $stages['DEMO-PACK']]
                    : [$stages['DEMO-CUT'], $stages['DEMO-SEW'], $stages['DEMO-EMBROIDERY'], $stages['DEMO-PACK']];
                if (array_column($recipe, 'stage_id') !== $expected || DB::table('workshop_batches')->where('product_id', $product->id)->exists()) {
                    continue;
                }
                $extra = [['stage_id' => $plan->id, 'materials' => []]];
                if ($cap) {
                    $group = $product->optionGroups()->where('name', 'التطريز')->first();
                    $option = $group?->values()->where('name', 'مطرّز')->first();
                    if (! $option) {
                        continue;
                    }
                    $extra[] = ['stage_id' => $stages['DEMO-EMBROIDERY'], 'materials' => []];
                    foreach ($extra as $step) {
                        DB::table('workshop_conditions')->insertOrIgnore(['product_id' => $product->id,
                            'stage_id' => $step['stage_id'], 'group_id' => $group->id, 'option_id' => $option->id]);
                    }
                }
                array_splice($recipe, $cap ? 1 : 2, 0, $extra);
                ProductRecipe::save($product, json_encode($recipe, JSON_THROW_ON_ERROR));
            }
        });
    }
}
