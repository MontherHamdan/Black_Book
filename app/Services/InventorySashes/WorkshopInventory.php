<?php

namespace App\Services\InventorySashes;

use App\Models\InventorySashes\Product;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class WorkshopInventory
{
    public function __construct(private WorkshopStock $stock, private WorkshopOrders $orders) {}

    public function shelves()
    {
        return DB::table('workshop_locations')->where('kind', 'plain')->whereNull('order_id')
            ->orderBy('stand')->orderBy('shelf');
    }

    public function freeOnShelf(string $variant, int $location)
    {
        $profile = DB::table('workshop_blank_profiles')->where('variant', $variant)->value('id');
        $free = $profile ? DB::table('workshop_units as u')->where('u.blank_id', $profile)
            ->whereNull('u.line_id')->whereNull('u.stage_id')->whereNull('u.withdrawal_id')->whereNull('u.picked_at')
            : $this->stock->available($variant);

        return $free->where('u.location_id', $location);
    }

    public function inventory(?DashboardScope $scope = null): Collection
    {
        $prepared = DB::table('workshop_units as u')
            ->when($scope, fn ($query) => $scope->units($query))
            ->join('workshop_blank_profiles as p', 'p.id', 'u.blank_id')
            ->whereNull('u.withdrawal_id')->whereNull('u.picked_at')->whereNull('u.worker_id')
            ->whereNull('u.stage_id')->whereNotNull('u.location_id')
            ->where(fn ($q) => $q->whereNull('u.line_id')->orWhere('u.step', 0)
                ->orWhereExists(fn ($loc) => $loc->from('workshop_locations as loc')
                    ->whereColumn('loc.id', 'u.location_id')->where('loc.kind', 'plain')
                    ->whereColumn('u.step', 'p.depth')))
            ->selectRaw("p.variant, MAX(p.label) AS label, u.location_id, MIN(u.batch_id) AS batch_id,
                CASE WHEN u.line_id IS NULL THEN 'free' ELSE 'allocated' END AS stock_state, COUNT(*) AS qty")
            ->groupBy('p.variant', 'u.location_id', 'stock_state')->get()->groupBy('variant')
            ->map(fn ($items, $variant) => [
                'variant' => $variant, 'label' => $items->first()->label, 'batch' => $items->first()->batch_id,
                'available' => $items->sum('qty'), 'reserved' => $items->where('stock_state', 'allocated')->sum('qty'),
                'missing' => 0, 'toProduce' => 0, 'line' => null, 'locations' => $items->groupBy('location_id'),
                'prepared' => true,
            ]);

        return $this->stock->balances(splitStock: true, scope: $scope)->map(fn ($row) => [
            'variant' => $row['variant'], 'label' => $row['label'], 'batch' => $row['batch'],
            'available' => $row['available'], 'reserved' => $row['demand'], 'missing' => $row['shortage'],
            'toProduce' => $row['missing'], 'line' => $row['line']->id ?? null, 'locations' => $row['locations'],
        ])->concat($prepared)->map(function ($row) {
            $held = (int) $row['locations']->flatten(1)->where('stock_state', 'allocated')->sum('qty');

            return $row + ['held' => $held, 'free' => $row['available'] - $held];
        })->sortBy('label')->sortByDesc('missing')->values();
    }

    public function sewn(): Collection
    {
        return DB::table('workshop_units as u')->join('workshop_sewing_runs as r', 'u.sewing_run_id', 'r.id')
            ->leftJoin('workshop_locations as p', 'p.id', 'u.location_id')
            ->whereNull('u.line_id')->whereNull('u.withdrawal_id')->groupBy('r.id', 'r.label', 'u.stage_id', 'p.stand', 'p.shelf')
            ->selectRaw('r.id, r.label, u.stage_id, p.stand, p.shelf, COUNT(*) AS quantity')->orderByDesc('r.id')->get();
    }

    /** A stock run stops at the selected checkpoint, using surplus cut pieces when applicable. */
    public function prepare(array $input, int $actor): int
    {
        return DB::transaction(function () use ($input, $actor) {
            $product = Product::lockForUpdate()->findOrFail($input['product_id']);
            $existing = DB::table('workshop_sewing_runs')->where('submission', $input['submission'])->lockForUpdate()->first();
            if ($existing) {
                abort_unless($existing->created_by === $actor, 403);

                return $existing->id;
            }
            $spec = $this->stock->specification($product, $input);
            $route = $this->stock->recipe($product, $spec);
            $recipe = json_decode($route['recipe'], true, flags: JSON_THROW_ON_ERROR);
            $base = $route['stock_steps'];
            $target = (int) ($input['completed_stage'] ?? $recipe[$base]['stage_id'] ?? 0);
            $profile = WorkshopBlanks::opening($product, $spec, $route, ['completed_stage' => $target] + $input);
            WorkshopStock::check((bool) $profile, 'لإنتاج المقصوص وحده استخدم أمر القص.');
            $useCutStock = $base && ($recipe[0]['stock_after'] ?? true) && empty($input['from_start']);
            if ($useCutStock && ! isset($input['from_start']) && ! $this->stock->available($spec['variant'])->exists()) {
                $useCutStock = false;
            }
            $start = $useCutStock ? $base : 0;
            $steps = array_slice($recipe, $start, $base + $profile->depth - $start);
            if ($useCutStock) {
                $this->stock->allocate($spec['variant']);
                $ids = $this->stock->available($spec['variant'])->orderBy('u.id')->limit($input['quantity'])->lockForUpdate()->pluck('u.id');
                WorkshopStock::check($ids->count() === (int) $input['quantity'],
                    'المتاح بعد حجز طلبات الزبائن '.$ids->count().' قطعة. أكمل القص أولاً أو خفّض الكمية.');
            } else {
                if ($base) {
                    $route['origin'] = 'run_cut';
                }
                $batch = $this->stock->batch($spec, $route, $input['quantity'], $actor, (string) Str::uuid());
                $ids = DB::table('workshop_units')->where('batch_id', $batch)->pluck('id');
            }
            $spec['options'] = $profile->options;
            $spec['label'] = $profile->label;
            $run = DB::table('workshop_sewing_runs')->insertGetId($spec + [
                'submission' => $input['submission'], 'quantity' => $ids->count(), 'sewing_step' => json_encode($steps, JSON_THROW_ON_ERROR),
                'created_by' => $actor, 'created_at' => now(),
            ]);
            DB::table('workshop_units')->whereIntegerInRaw('id', $ids)->update([
                'self_service' => true, 'stage_id' => $steps[0]['stage_id'], 'sewing_run_id' => $run, 'step' => 0, 'blank_id' => $profile->id,
            ]);

            return $run;
        }, 3);
    }

    /** Opening receipts add previously unrecorded blanks. Counts replace only the free shelf balance. */
    public function record(array $input, int $actor): object
    {
        return DB::transaction(function () use ($input, $actor) {
            $product = Product::lockForUpdate()->findOrFail($input['product_id']);
            $previous = DB::table('workshop_stock_entries')->where('submission', $input['submission'])->first();
            if ($previous) {
                WorkshopStock::check($previous->created_by === $actor, 'أعد فتح النموذج ثم حاول مجددًا.');

                return $previous;
            }

            $location = $input['location_id'];
            if ($location === 'new') {
                $location = $this->orders->location([
                    'stand' => $input['stand'], 'shelf' => $input['shelf'] ?? '', 'kind' => 'plain',
                ]);
            }
            $place = $this->shelves()->where('id', $location)->lockForUpdate()->first();
            WorkshopStock::check((bool) $place, 'اختر موقعًا للسادة غير مخصّص لطلب.');
            $spec = $this->stock->specification($product, $input);
            $counting = $input['kind'] === 'count';
            $route = $this->stock->recipe($product, $spec, allowUnconfigured: true);
            $profile = $counting
                ? DB::table('workshop_blank_profiles')->where('variant', $input['variant'])->where('product_id', $product->id)->first()
                : WorkshopBlanks::opening($product, $spec, $route, $input);
            if ($counting && $profile) {
                WorkshopStock::check(DB::table('workshop_units as u')->join('workshop_batches as b', 'u.batch_id', 'b.id')
                    ->where('u.blank_id', $profile->id)->where('b.variant', $spec['variant'])->exists(), 'تحقّق من مواصفات الجرد.');
            }
            $variant = $profile->variant ?? $spec['variant'];
            $free = $this->freeOnShelf($variant, $place->id);
            $before = (clone $free)->count();
            if ($counting) {
                WorkshopStock::check($variant === $input['variant'] && $before === (int) $input['expected'],
                    'تغيّر الرصيد أو مواصفات الصنف. افتح الجرد من جديد وتحقّق من العدد.');
            } else {
                $opened = DB::table('workshop_stock_entries')->where('variant', $variant)->where('location_id', $place->id)
                    ->where('kind', 'opening')->exists();
                WorkshopStock::check(! $opened, 'سُجّل الرصيد الافتتاحي لهذا الصنف في هذا الموقع. استخدم جرد الرف لتعديل المتاح.');
            }

            $delta = (int) $input['quantity'] - ($counting ? $before : 0);
            WorkshopStock::check($delta !== 0, 'العدد مطابق للرصيد المسجّل. لا حاجة لتعديل الكمية.');
            WorkshopStock::check(abs($delta) <= 10000, 'أقصى تغيير في الحركة الواحدة 10,000 قطعة.');
            $batch = null;
            $allocated = 0;
            if ($delta > 0) {
                $batch = $this->stock->batch($spec, $route, $delta, $actor, (string) Str::uuid(), readyLocation: $place->id);
                if ($profile) {
                    DB::table('workshop_units')->where('batch_id', $batch)->update(['blank_id' => $profile->id]);
                }
                $this->stock->allocate($spec['variant']);
                $allocated = DB::table('workshop_units')->where('batch_id', $batch)->whereNotNull('line_id')->count();
            }

            $entry = [
                'submission' => $input['submission'], 'created_by' => $actor, 'created_at' => now(),
                'kind' => $input['kind'], 'note' => $input['note'] ?? null, 'variant' => $variant,
                'label' => $profile->label ?? $spec['label'], 'location_id' => $place->id, 'before_qty' => $before,
                'delta' => $delta, 'batch_id' => $batch, 'allocated' => $allocated,
            ];
            $id = DB::table('workshop_stock_entries')->insertGetId($entry);
            if ($delta < 0) {
                // Keep the unit and its production history. Only unreserved blanks may be written off.
                $ids = $free->orderByDesc('u.id')->limit(-$delta)->lockForUpdate()->pluck('u.id');
                WorkshopStock::check($ids->count() === -$delta, 'تغيّر رصيد الرف. أعد الجرد.');
                DB::table('workshop_units')->whereIn('id', $ids)->update(['withdrawal_id' => $id]);
            }

            return (object) $entry;
        }, 3);
    }
}
