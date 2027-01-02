<?php

namespace App\Services\InventorySashes;

use App\Models\InventorySashes\Product;
use Brick\Math\BigDecimal;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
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

    public static function isCut(object $stage): bool
    {
        return in_array(strtoupper($stage->code), ['DEMO-CUT', 'CUT', 'CUTTING'], true)
            || preg_match('/^(?:مرحلة\s+)?(?:ال)?قص\b/u', trim($stage->name_ar));
    }

    /** In supervised production cap sewing follows reservation, including for plain orders. */
    public static function perOrder(Product $product, object $stage): bool
    {
        return $stage->per_order || ($product->wear_kind === 'cap' && WorkshopBlanks::sewing($stage));
    }

    public function recipe(Product $product, array $spec, bool $allowUnconfigured = false, bool $legacy = false): array
    {
        $selfService = ! $legacy && config('workshop.self_service', true);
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
            if (! $selfService && ! self::perOrder($product, $stage)) {
                self::check($stock === count($recipe), 'رتّب مراحل المخزون قبل مراحل تخصيص الطلب في مسار المنتج.');
                $stock++;
            }
            $recipe[] = $step;
        }
        self::check(count($recipe) > 0 || ($allowUnconfigured && ! $steps), 'حدّد مراحل الإنتاج للمنتج أولاً.');

        // Keep the leading cut separate for the cutter's quantity queue, even when
        // it feeds the next worker directly. Only enabled steps can replenish shelves.
        if ($selfService && $recipe) {
            $cut = self::isCut($stages[$recipe[0]['stage_id']]);
            $last = count($recipe) - 1;
            if ($last && $stages[$recipe[$last]['stage_id']]->code === 'DEMO-PACK'
                && WorkshopOrderStages::role($stages[$recipe[$last - 1]['stage_id']]) === 'التطريز') {
                array_pop($recipe);
            }

            return ['recipe' => json_encode($recipe, JSON_THROW_ON_ERROR), 'stock_steps' => (int) $cut,
                'origin' => $cut ? 'cut' : 'direct'];
        }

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
            if (isset($request['order_line'])) {
                $need = $this->orderLineNeed($request['order_line']);
                self::check($need && $need['line']->variant === $spec['variant'] && $request['quantity'] <= $need['missing'],
                    'راجع مواصفات المنتج والكمية الناقصة لهذا الطلب قبل إنشاء أمر الإنتاج.');
            }
            $route = $this->recipe($product, $spec);
            self::check($route['stock_steps'] > 0, 'هذا المنتج ينفّذ مباشرة عند إدخال طلب الزبون.');
            if (isset($route['origin'])) {
                $recipe = json_decode($route['recipe'], true, flags: JSON_THROW_ON_ERROR);
                self::check(($recipe[0]['stock_after'] ?? true)
                    && (int) ($request['completed_stage'] ?? $recipe[0]['stage_id']) === $recipe[0]['stage_id'],
                    'القص غير محدّد للتخزين. اختر مرحلة مفعّلة من أمر تجهيز المخزون.');
            }

            return $this->batch($spec, $route, $request['quantity'], $creator, $request['submission']);
        }, 3);
    }

    public function batch(array $spec, array $route, int $quantity, ?int $creator, string $key, ?int $line = null, ?int $readyLocation = null): int
    {
        if ($readyLocation && isset($route['origin'])) {
            $route['origin'] = 'opening';
        }
        $batch = DB::table('workshop_batches')->insertGetId($spec + $route + [
            'created_by' => $creator, 'submission' => $key, 'created_at' => now(), 'quantity' => $quantity,
        ]);
        // A counted blank has already completed every stock step. Only personalization remains.
        $stage = $readyLocation ? null : json_decode($route['recipe'], true, flags: JSON_THROW_ON_ERROR)[0]['stage_id'];
        $worker = match ($route['origin'] ?? null) {
            'cut', 'auto_cut', 'run_cut', 'order_cut' => WorkshopCutting::worker($stage),
            null => WorkshopOrderAssignments::workerForStage($line, $stage),
            default => null,
        };
        for ($i = 0; $i < $quantity; $i += 250) {
            DB::table('workshop_units')->insert(array_fill(0, min(250, $quantity - $i), [
                'batch_id' => $batch, 'self_service' => isset($route['origin']), 'stage_id' => $stage, 'line_id' => $line, 'worker_id' => $worker,
                'location_id' => $readyLocation, 'step' => $readyLocation ? $route['stock_steps'] : 0,
            ]));
        }

        return $batch;
    }

    public function available(string $variant, bool $includeTransfers = false): Builder
    {
        return DB::table('workshop_units as u')->join('workshop_batches as b', 'b.id', 'u.batch_id')
            ->where('b.variant', $variant)->whereNull('u.line_id')->whereNull('u.stage_id')
            ->unless($includeTransfers, fn ($q) => $q->whereNotNull('u.location_id'))
            ->whereNull('u.blank_id')->whereNull('u.sewing_run_id')->whereNull('u.withdrawal_id')->whereNull('u.picked_at');
    }

    private function waiting(array $variants, ?DashboardScope $scope = null): Collection
    {
        // Sewn stock may serve both a plain and a personalised option of the same product.
        $products = DB::table('workshop_lines')->whereIn('variant', $variants)->select('product_id');
        $batches = DB::table('workshop_batches')->whereIn('variant', $variants)->select('product_id');

        return DB::table('workshop_lines as l')->join('workshop_orders as o', 'o.id', 'l.order_id')
            ->when($scope, fn ($query) => $scope->demand($query))
            ->whereNull('o.dispatched_at')->leftJoin('workshop_units as u', 'u.line_id', 'l.id')
            ->whereIn('l.product_id', $products->union($batches))
            ->groupBy('l.id', 'l.order_id', 'l.product_id', 'l.variant', 'l.quantity', 'o.created_at')
            ->orderBy('o.created_at')->orderBy('l.order_id')->orderBy('l.id')
            ->havingRaw('COUNT(u.id) < l.quantity')->selectRaw('l.id, l.order_id, l.product_id, l.variant, l.quantity - COUNT(u.id) AS needed')->get();
    }

    public function lineShortages(array $variants): array
    {
        return array_map(fn ($row) => $row['missing'], $this->lineCoverage($variants));
    }

    /** Reserved pieces already have a line. Project the rest in FIFO order, using blanks before work in progress. */
    public function lineCoverage(array $variants): array
    {
        if (! $variants) {
            return [];
        }
        $supply = DB::table('workshop_units as u')->join('workshop_batches as b', 'b.id', 'u.batch_id')
            ->leftJoin('production_stages as s', 's.id', 'u.stage_id')
            ->whereIn('b.variant', $variants)->whereNull('u.line_id')->whereNull('u.blank_id')->whereNull('u.sewing_run_id')->whereNull('u.withdrawal_id')->whereNull('u.picked_at')
            ->groupBy('b.variant', 'u.step', 'u.stage_id', 's.name_ar')
            ->selectRaw('b.variant, u.stage_id, s.name_ar, COUNT(*) AS qty')
            ->orderByRaw('u.stage_id IS NULL DESC')->orderByDesc('u.step')->orderBy('u.stage_id')
            ->get()->groupBy('variant');
        $coverage = [];
        $waiting = $this->waiting($variants);
        $runs = WorkshopBlanks::matchSupply($waiting, reserve: false);
        foreach ($waiting->whereIn('variant', $variants) as $line) {
            $missing = (int) $line->needed;
            $available = 0;
            $production = $runs[$line->id] ?? [];
            foreach ($supply->get($line->variant, []) as $pool) {
                $take = min($missing, (int) $pool->qty);
                if (! $take) {
                    continue;
                }
                if ($pool->stage_id === null) {
                    $available += $take;
                } else {
                    $production[$pool->name_ar] = ($production[$pool->name_ar] ?? 0) + $take;
                }
                $pool->qty -= $take;
                $missing -= $take;
                if (! $missing) {
                    break;
                }
            }
            $coverage[$line->id] = compact('available', 'production', 'missing');
        }

        return $coverage;
    }

    public function orderLineNeed(int $id): ?array
    {
        $line = DB::table('workshop_lines')->find($id);
        $shortages = $line ? $this->lineShortages([$line->variant]) : [];
        if (empty($shortages[$id])) {
            return null;
        }

        // Earlier lines receive the next blanks first. Include only the shortfall through this line.
        $earlier = collect($shortages)->takeUntil(fn ($n, $key) => $key === $id)->sum();
        $missing = $shortages[$id] + $earlier;

        return compact('line', 'missing', 'earlier');
    }

    /** The caller locks the product before recording demand. Pending cuts already count as supply. */
    public function cover(string $variant, int $order, ?int $actor): void
    {
        $this->allocate($variant, $order);
        $sample = DB::table('workshop_lines')->where('variant', $variant)->where('order_id', $order)
            ->whereNotNull('work_route')->first(['product_id', 'variant', 'label', 'options']);
        if (! $sample) {
            return;
        }
        $missing = array_sum($this->lineShortages([$variant]));
        if (! $missing) {
            return;
        }
        $route = $this->recipe(Product::findOrFail($sample->product_id), (array) $sample);
        if ($route['stock_steps'] && isset($route['origin'])) {
            $recipe = json_decode($route['recipe'], true, flags: JSON_THROW_ON_ERROR);
            $route['origin'] = ($recipe[0]['stock_after'] ?? true) ? 'auto_cut' : 'order_cut';
            for (; $missing > 0; $missing -= 10000) {
                $this->batch((array) $sample, $route, min(10000, $missing), $actor, (string) Str::uuid());
            }
        }
    }

    /** Match oldest outstanding demand against completed, unreserved blanks of the same specification. */
    public function allocate(string $variant, ?int $deferOrder = null): void
    {
        $waiting = $this->waiting([$variant]);
        if ($waiting->isEmpty()) {
            return;
        }
        $before = $waiting->pluck('needed', 'id');
        WorkshopBlanks::matchSupply($waiting, reserve: true);
        $orders = $waiting->filter(fn ($line) => $before[$line->id] > $line->needed)->pluck('order_id');
        WorkshopBlanks::matchSupply($waiting, reserve: false);
        $waiting = $waiting->where('variant', $variant)->where('needed', '>', 0);
        $units = $this->available($variant, includeTransfers: true)
            ->orderBy('u.id')->limit((int) $waiting->sum('needed'))->lockForUpdate()
            ->get(['u.id', 'u.step', 'b.recipe', 'b.id as batch_id', 'b.product_id', 'b.options']);

        if ($units->isNotEmpty()) {
            $this->assignBase($waiting, $units);
            $orders = $orders->merge($waiting->take($units->count())->pluck('order_id'));
        }
        WorkshopOrderStatus::sync($orders->unique()->reject(fn ($id) => $id === $deferOrder)->values()->all());
    }

    private function assignBase(Collection $waiting, Collection $units): void
    {
        $lineIds = $waiting->take($units->count())->pluck('id')->all();
        $routes = DB::table('workshop_lines')->whereIn('id', $lineIds)->whereNotNull('work_route')->pluck('work_route', 'id');
        $workers = WorkshopOrderAssignments::workersForLines(array_diff($lineIds, $routes->keys()->all()));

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
            $personal = $routes->has($line->id);
            $first = $personal ? (json_decode($routes[$line->id], true)[0]['stage_id'] ?? 0) : null;
            $groups = [];
            for ($i = 0; $i < $line->needed && isset($units[$index]); $i++) {
                $unit = $units[$index++];
                $stage = $first ?? json_decode($unit->recipe, true, flags: JSON_THROW_ON_ERROR)[$unit->step]['stage_id'] ?? 0;
                $groups[$stage][] = $unit->id;
            }
            foreach ($groups as $stage => $ids) {
                DB::table('workshop_units')->whereIn('id', $ids)->update([
                    'line_id' => $line->id, 'stage_id' => $stage ?: null, 'worker_id' => $workers[$line->id][$stage] ?? null,
                    'self_service' => $personal,
                ] + ($personal ? ['step' => 0] : []));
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
        return $this->balances()->filter(fn ($row) => $row['line'] !== null)->values()->all();
    }

    /**
     * Allocation earmarks a blank for an order, but the first worker's claim consumes it.
     * Later handoffs clear worker_id, so also check the route position. New orders restart
     * at step zero after cutting. Older orders continue from their batch's stock steps.
     */
    public function balances(bool $splitStock = false, ?DashboardScope $scope = null): Collection
    {
        $orders = DB::table('workshop_lines as l')->join('workshop_orders as o', 'o.id', 'l.order_id')
            ->when($scope, fn ($query) => $scope->demand($query))
            ->whereNull('o.dispatched_at')->selectRaw('l.variant, MIN(l.id) AS sample, SUM(l.quantity) AS quantity')
            ->groupBy('l.variant')->get()->keyBy('variant');
        $lines = DB::table('workshop_lines')->whereIn('id', $orders->pluck('sample'))->get()->keyBy('id');

        // Prepared blanks cover demand only when matched to a line. In the stock table
        // those units have their own row, so remove them from the base demand as well.
        // A direct job may be ready for the worker without occupying a shelf.
        $prepared = $splitStock ? "WHEN u.blank_id IS NOT NULL
            OR (u.line_id IS NOT NULL AND u.self_service = 1 AND u.location_id IS NULL) THEN 'started'" : '';
        $state = "CASE
            $prepared
            WHEN u.stock_pick = 1 THEN 'started'
            WHEN u.self_service = 1 AND u.line_id IS NOT NULL AND u.stage_id IS NULL AND u.blank_id IS NULL
                AND u.step = 0 AND u.location_id IS NOT NULL AND u.picked_at IS NULL THEN 'allocated'
            WHEN b.origin = 'order_cut' AND u.stage_id IS NULL AND u.line_id IS NULL THEN 'transfer'
            WHEN u.line_id IS NULL THEN CASE WHEN u.stage_id IS NULL THEN 'free' ELSE 'pending' END
            WHEN u.stage_id IS NOT NULL AND u.worker_id IS NULL AND u.bag_id IS NULL
                AND u.report_id IS NULL AND u.help_id IS NULL AND u.picked_at IS NULL
                AND u.step = CASE WHEN u.self_service = 1 THEN 0 ELSE b.stock_steps END
                THEN 'allocated'
            ELSE 'started' END";
        $groups = DB::table('workshop_units as u')->join('workshop_batches as b', 'b.id', 'u.batch_id')
            ->when($scope, fn ($query) => $scope->units($query))
            ->leftJoin('workshop_lines as l', 'l.id', 'u.line_id')->leftJoin('workshop_orders as o', 'o.id', 'l.order_id')
            ->leftJoin('production_stages as s', 's.id', 'u.stage_id')
            ->where(fn ($q) => $q->whereNotNull('u.line_id')
                ->orWhere(fn ($q) => $q->whereNull('u.sewing_run_id')->whereNull('u.blank_id')))
            ->whereNull('u.withdrawal_id')->whereNull('o.dispatched_at')
            ->where(fn ($q) => $q->whereNull('u.picked_at')->orWhereNotNull('u.line_id'))
            ->selectRaw("COALESCE(l.variant, b.variant) as variant, MAX(b.label) AS label,
                MIN(CASE WHEN l.variant IS NULL OR l.variant = b.variant THEN b.id END) AS batch_id, u.location_id, s.name_ar,
                $state AS stock_state, COUNT(*) AS qty")
            ->groupBy('l.variant', 'b.variant', 'u.location_id', 's.name_ar', 'stock_state')
            ->get()->groupBy('variant');

        $waiting = $this->waiting($orders->keys()->all(), $scope);
        $runs = WorkshopBlanks::matchSupply($waiting, reserve: false, scope: $scope);
        $pending = [];
        foreach ($waiting as $need) {
            foreach ($runs[$need->id] ?? [] as $stage => $qty) {
                $pending[$need->variant][$stage] = ($pending[$need->variant][$stage] ?? 0) + $qty;
            }
        }

        return $groups->keys()->merge($orders->keys())->unique()->map(function ($variant) use ($groups, $orders, $lines, $pending) {
            $items = $groups->get($variant, collect());
            $order = $orders->get($variant);
            $line = $order ? $lines->get($order->sample) : null;
            $blanks = $items->whereIn('stock_state', ['free', 'allocated']);
            $available = $blanks->sum('qty');
            $demand = max(0, (int) ($order->quantity ?? 0) - $items->where('stock_state', 'started')->sum('qty'));
            $ready = min($demand, $available);
            $shortage = $demand - $ready;

            // Unfinished cuts are not available yet. Only request production for the uncovered balance.
            $working = $pending[$variant] ?? [];
            $missing = max(0, $shortage - array_sum($working));
            foreach ($items->where('stock_state', 'pending') as $group) {
                if (! $missing) {
                    break;
                }
                $count = min($missing, $group->qty);
                $working[$group->name_ar] = ($working[$group->name_ar] ?? 0) + $count;
                $missing -= $count;
            }

            return compact('line', 'variant', 'available', 'demand', 'ready', 'shortage', 'working', 'missing') + [
                'label' => $line->label ?? $items->first()->label,
                'batch' => $items->min('batch_id'),
                'locations' => $blanks->groupBy('location_id'),
            ];
        });
    }
}
