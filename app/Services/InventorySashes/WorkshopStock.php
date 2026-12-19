<?php

namespace App\Services\InventorySashes;

use App\Models\InventorySashes\Product;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WorkshopStock
{
    public static function check(bool $ok, string $message): void
    {
        if (! $ok) {
            throw ValidationException::withMessages(['workshop' => $message]);
        }
    }

    /** The caller holds the product lock throughout allocation. Thread and customer text belong to the order. */
    public function specification(Product $product, array $input): array
    {
        self::check($product->is_active, 'المنتج غير مفعّل.');
        $options = [];
        $label = [$product->name];
        if ($product->colors->isNotEmpty()) {
            $color = $product->colors->find((int) ($input['color'] ?? 0));
            self::check((bool) $color, 'اختر لون المنتج.');
            $label[] = $color->name;
            $options['color'] = $color->id;
        }
        foreach ($product->optionGroups as $group) {
            if ($group->display === 'swatch') {
                continue;
            }
            $id = (int) ($input['options'][$group->id] ?? 0);
            $choice = $group->values->find($id);
            self::check($choice || (! $id && ! $group->is_required), 'تحقق من خيار '.$group->name);
            if ($choice) {
                $options[$group->id] = $choice->id;
                $label[] = $group->name.' '.$choice->name;
            }
        }
        ksort($options);
        $encoded = json_encode($options, JSON_THROW_ON_ERROR);

        return ['product_id' => $product->id, 'label' => implode(' · ', $label),
            'options' => $encoded, 'variant' => hash('sha256', $product->id.'|'.$encoded)];
    }

    public function recipe(Product $product, array $spec, bool $allowUnconfigured = false): array
    {
        $steps = ProductRecipe::read($product);
        $stages = DB::table('production_stages')->whereIn('id', array_column($steps, 'stage_id'))->get()->keyBy('id');
        $stock = 0;
        $recipe = [];
        $choices = json_decode($spec['options'], true, flags: JSON_THROW_ON_ERROR);
        $conditions = DB::table('workshop_conditions')->where('product_id', $product->id)->get()->keyBy('stage_id');
        foreach ($steps as $step) {
            $stage = $stages[$step['stage_id']];
            $condition = $conditions->get($stage->id);
            if ($condition && ($choices[$condition->group_id] ?? null) !== $condition->option_id) {
                continue;
            }
            self::check((bool) $stage->is_active, 'المرحلة غير مفعّلة في مسار المنتج: '.$stage->name_ar);
            if (! $stage->per_order) {
                self::check($stock === count($recipe), 'رتّب مراحل المخزون قبل مراحل تخصيص الطلب في مسار المنتج.');
                $stock++;
            }
            $recipe[] = $step;
        }
        self::check(count($recipe) > 0 || ($allowUnconfigured && ! $steps), 'حدّد مراحل الإنتاج للمنتج أولاً.');

        return ['recipe' => json_encode($recipe, JSON_THROW_ON_ERROR), 'stock_steps' => $stock];
    }

    public function start(array $request, int $creator): int
    {
        return DB::transaction(function () use ($request, $creator) {
            $product = Product::lockForUpdate()->findOrFail($request['product_id']);
            $existing = DB::table('workshop_batches')->where('submission', $request['submission'])->value('id');
            if ($existing) {
                return $existing;
            }
            $spec = $this->specification($product, $request);
            $route = $this->recipe($product, $spec);
            self::check($route['stock_steps'] > 0, 'هذا المنتج ينفّذ مباشرة عند إدخال طلب الزبون.');

            return $this->batch($spec, $route, $request['quantity'], $creator, $request['submission']);
        }, 3);
    }

    public function batch(array $spec, array $route, int $quantity, ?int $creator, string $key, ?int $line = null, ?int $readyLocation = null): int
    {
        $batch = DB::table('workshop_batches')->insertGetId($spec + $route + [
            'created_by' => $creator, 'submission' => $key, 'created_at' => now(), 'quantity' => $quantity,
        ]);
        // A counted blank has already completed every stock step. Only personalization remains.
        $stage = $readyLocation ? null : json_decode($route['recipe'], true, flags: JSON_THROW_ON_ERROR)[0]['stage_id'];
        for ($i = 0; $i < $quantity; $i += 250) {
            DB::table('workshop_units')->insert(array_fill(0, min(250, $quantity - $i), [
                'batch_id' => $batch, 'stage_id' => $stage, 'line_id' => $line,
                'location_id' => $readyLocation, 'step' => $readyLocation ? $route['stock_steps'] : 0,
            ]));
        }

        return $batch;
    }

    public function available(string $variant): \Illuminate\Database\Query\Builder
    {
        return DB::table('workshop_units as u')->join('workshop_batches as b', 'b.id', 'u.batch_id')
            ->where('b.variant', $variant)->whereNull('u.line_id')->whereNull('u.stage_id')
            ->whereNull('u.withdrawal_id')->whereNull('u.picked_at');
    }

    /** Match oldest outstanding demand against completed, unreserved blanks of the same specification. */
    public function allocate(string $variant): void
    {
        $waiting = DB::table('workshop_lines as l')->join('workshop_orders as o', 'o.id', 'l.order_id')
            ->whereNull('o.dispatched_at')->leftJoin('workshop_units as u', 'u.line_id', 'l.id')
            ->where('l.variant', $variant)->groupBy('l.id', 'l.quantity')->orderBy('l.id')
            ->havingRaw('COUNT(u.id) < l.quantity')->selectRaw('l.id, l.quantity - COUNT(u.id) AS needed')->get();
        if ($waiting->isEmpty()) {
            return;
        }
        $units = $this->available($variant)
            ->orderBy('u.id')->limit((int) $waiting->sum('needed'))->lockForUpdate()
            ->get(['u.id', 'u.step', 'b.recipe', 'b.id as batch_id', 'b.product_id', 'b.options']);

        // Blanks counted before the product had a route still require personalization on reservation.
        $deferred = $units->whereStrict('recipe', '[]');
        if ($deferred->isNotEmpty()) {
            $sample = $deferred->first();
            $route = $this->recipe(Product::findOrFail($sample->product_id), ['options' => $sample->options]);
            $batches = $deferred->pluck('batch_id')->unique();
            DB::table('workshop_batches')->whereIn('id', $batches)->update($route);
            DB::table('workshop_units')->whereIn('batch_id', $batches)->whereNull('withdrawal_id')
                ->update(['step' => $route['stock_steps']]);
            foreach ($deferred as $blank) {
                $blank->step = $route['stock_steps'];
                $blank->recipe = $route['recipe'];
            }
        }
        $index = 0;
        foreach ($waiting as $line) {
            $groups = [];
            for ($i = 0; $i < $line->needed && isset($units[$index]); $i++) {
                $unit = $units[$index++];
                $stage = json_decode($unit->recipe, true, flags: JSON_THROW_ON_ERROR)[$unit->step]['stage_id'] ?? 0;
                $groups[$stage][] = $unit->id;
            }
            foreach ($groups as $stage => $ids) {
                DB::table('workshop_units')->whereIn('id', $ids)->update(['line_id' => $line->id, 'stage_id' => $stage ?: null]);
            }
            if (! isset($units[$index])) {
                break;
            }
        }
    }

    /** Fixed-point amounts, one deduction per approved report, in stock ID lock order. */
    public function materials(array $step, int $quantity, bool $deduct = false): array
    {
        $items = DB::table('stock_items')->whereIn('id', array_column($step['materials'], 'stock_item_id'))->orderBy('id');
        $stock = ($deduct ? $items->lockForUpdate() : $items)->get()->keyBy('id');
        $usage = [];
        foreach ($step['materials'] as $row) {
            $item = $stock->get($row['stock_item_id']);
            self::check((bool) $item, 'إحدى مواد أمر الإنتاج لم تعد متوفرة.');
            $amount = BigDecimal::of($row['quantity_per_piece'])->multipliedBy($quantity);
            $left = BigDecimal::of($item->quantity)->minus($amount);
            if ($deduct) {
                self::check(! $left->isNegative(), 'الرصيد غير كافٍ من '.$item->name.'، المطلوب '.$amount.' '.$item->unit);
                DB::table('stock_items')->where('id', $item->id)->update(['quantity' => (string) $left, 'updated_at' => now()]);
            }
            $usage[] = ['id' => $item->id, 'name' => $item->name, 'amount' => (string) $amount,
                'unit' => $item->unit, 'before' => $item->quantity, 'after' => (string) $left];
        }

        return $usage;
    }

    public function needs(): array
    {
        $rows = [];
        $demand = DB::table('workshop_lines as l')->join('workshop_orders as o', 'o.id', 'l.order_id')
            ->whereNull('o.dispatched_at')->selectRaw('l.variant, MIN(l.id) AS sample, SUM(l.quantity) AS demand')
            ->groupBy('l.variant')->get();
        $lines = DB::table('workshop_lines')->whereIn('id', $demand->pluck('sample'))->get()->keyBy('id');
        $supply = DB::table('workshop_units as u')->join('workshop_batches as b', 'b.id', 'u.batch_id')
            ->whereNull('u.withdrawal_id')
            ->leftJoin('workshop_lines as l', 'l.id', 'u.line_id')->leftJoin('workshop_orders as o', 'o.id', 'l.order_id')
            ->leftJoin('production_stages as s', 'u.stage_id', 's.id')->whereNull('o.dispatched_at')
            ->selectRaw('b.variant, u.step, u.line_id IS NULL AS unclaimed, s.name_ar, COUNT(*) AS qty')
            ->groupBy('b.variant', 'u.step', 's.name_ar')->groupByRaw('u.line_id IS NULL')->get()->groupBy('variant');
        foreach ($demand as $row) {
            $line = $lines[$row->sample];
            $missing = (int) $row->demand;
            $ready = 0;
            $working = [];
            foreach ($supply->get($row->variant, collect())->sortByDesc('step') as $group) {
                $count = min($missing, $group->qty);
                if (! $count) {
                    break;
                }
                if (! $group->unclaimed || ! $group->name_ar) {
                    $ready += $count;
                } else {
                    $working[$group->name_ar] = ($working[$group->name_ar] ?? 0) + $count;
                }
                $missing -= $count;
            }
            $rows[] = ['line' => $line, 'demand' => $row->demand, 'ready' => $ready,
                'working' => $working, 'missing' => $missing];
        }

        return $rows;
    }
}
