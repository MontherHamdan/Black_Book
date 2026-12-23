<?php

namespace App\Services\InventorySashes;

use App\Models\InventorySashes\Product;
use App\Models\InventorySashes\ProductionStage;
use App\Models\InventorySashes\StockItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ProductRecipe
{
    public static function conditionalStages(Product $product): array
    {
        if (! $product->exists || ! Schema::hasTable('workshop_conditions')) {
            return [];
        }

        return DB::table('workshop_conditions')->where('product_id', $product->id)->pluck('stage_id')->all();
    }

    public static function read(Product $product): array
    {
        $steps = DB::table('product_stages')->where('product_id', $product->id)->orderBy('position')->get();
        $materials = DB::table('product_stage_materials')->whereIn('product_stage_id', $steps->pluck('id'))
            ->orderBy('id')->get()->groupBy('product_stage_id');

        return $steps->map(fn ($step) => [
            'stage_id' => $step->stage_id,
            'materials' => $materials->get($step->id, collect())->map(fn ($material) => [
                'stock_item_id' => $material->stock_item_id,
                'quantity_per_piece' => $material->quantity_per_piece,
            ])->values()->all(),
        ] + (isset($step->stock_after) ? ['stock_after' => (bool) $step->stock_after] : []))->all();
    }

    /** Called while holding the product lock. Array order is the production order. */
    public static function save(Product $product, string $json): void
    {
        $steps = json_decode($json, true);
        if (!is_array($steps) || !array_is_list($steps) || !str_starts_with(ltrim($json), '[')) {
            throw ValidationException::withMessages(['recipe' => 'تعذّر قراءة ترتيب المراحل.']);
        }
        Validator::make(['steps' => $steps], [
            'steps.*' => ['required', 'array:stage_id,materials,stock_after'],
            'steps.*.stock_after' => ['sometimes', 'boolean'],
            'steps.*.stage_id' => ['required', 'integer', 'min:1', 'distinct'],
            'steps.*.materials' => ['present', 'array'],
            'steps.*.materials.*' => ['required', 'array:stock_item_id,quantity_per_piece'],
            'steps.*.materials.*.stock_item_id' => ['required', 'integer', 'min:1'],
            'steps.*.materials.*.quantity_per_piece' => ['required', 'numeric', 'gt:0'],
        ])->validate();

        $query = DB::table('product_stages')->where('product_id', $product->id);
        $existing = (clone $query)->lockForUpdate()->get()->keyBy('stage_id');
        $stageIds = array_column($steps, 'stage_id');
        $stages = ProductionStage::whereKey($stageIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $materialIds = collect($steps)->pluck('materials')->collapse()->pluck('stock_item_id')->unique()->values();
        $items = StockItem::whereIn('id', $materialIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        (clone $query)->whereNotIn('stage_id', $stageIds)->delete();
        // Move retained positions out of the target range so two stages can swap places.
        (clone $query)->increment('position', max(count($steps), (int) $existing->max('position')) + 1);
        $conditional = self::conditionalStages($product);
        $personalized = false;
        foreach ($steps as $index => $step) {
            $stage = $stages->get($step['stage_id']);
            if (!$stage || (!$stage->is_active && !$existing->has($stage->id))) {
                throw ValidationException::withMessages(['recipe' => 'إحدى المراحل المحدّدة لم تعد متاحة.']);
            }
            $row = $existing->get($stage->id);
            $placement = ['position' => $index + 1];
            $personal = WorkshopOrderStages::role($stage) !== null;
            $blocked = $personal || ! $stage->is_active;
            if (array_key_exists('stock_after', $step)) {
                if ($step['stock_after'] && ($personalized || $blocked)) {
                    throw ValidationException::withMessages(['recipe' => 'يمكن تخزين القطع السادة فقط قبل التخطيط أو التطريز. راجع مرحلة '.$stage->name_ar]);
                }
                $placement['stock_after'] = (bool) $step['stock_after'];
            }
            if ($blocked && ! in_array($stage->id, $conditional, true)) {
                $personalized = true;
            }
            if ($row) {
                $stepId = $row->id;
                (clone $query)->where('id', $stepId)->update($placement);
            } else {
                $stepId = DB::table('product_stages')->insertGetId($placement + [
                    'product_id' => $product->id, 'stage_id' => $stage->id,
                ]);
            }

            $ids = array_column($step['materials'], 'stock_item_id');
            if (count($ids) !== count(array_unique($ids))) {
                throw ValidationException::withMessages(['recipe' => "المادة مكررة في مرحلة {$stage->name_ar}."]);
            }
            DB::table('product_stage_materials')->where('product_stage_id', $stepId)->whereNotIn('stock_item_id', $ids)->delete();
            $rows = [];
            foreach ($step['materials'] as $material) {
                $item = $items->get($material['stock_item_id']);
                if (!$item) {
                    throw ValidationException::withMessages(['recipe' => 'إحدى المواد المحدّدة لم تعد موجودة في المخزون.']);
                }
                Validator::make($material, ['quantity_per_piece' => [StockItem::quantityPattern($item->is_measured)]], [
                    'quantity_per_piece.regex' => "تحقّق من كمية {$item->name} في مرحلة {$stage->name_ar} ووحدة حسابها.",
                ])->validate();
                $rows[] = ['product_stage_id' => $stepId] + $material;
            }
            DB::table('product_stage_materials')->upsert($rows, ['product_stage_id', 'stock_item_id'], ['quantity_per_piece']);
        }
    }
}
