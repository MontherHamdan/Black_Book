<?php

namespace App\Services\InventorySashes;

use App\Models\InventorySashes\Product;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class WorkshopHandoffs
{
    public function __construct(private WorkshopStock $stock, private WorkshopProduction $production) {}

    private function active(bool $includeWaiting = false): Builder
    {
        return DB::table('workshop_units as u')
            ->join('workshop_batches as b', 'b.id', 'u.batch_id')
            ->leftJoin('workshop_lines as l', 'l.id', 'u.line_id')
            ->where('u.self_service', true)->whereNotNull('u.stage_id')
            ->whereNull('u.picked_at')->whereNull('u.withdrawal_id')
            ->whereNull('u.report_id')
            ->unless($includeWaiting, fn ($q) => $q->whereNull('u.help_id'));
    }

    private function cutQueue(int $actor): Builder
    {
        return $this->active()->where('u.worker_id', $actor)->whereNull('u.bag_id')
            ->whereNull('u.line_id')->where('u.step', 0)
            ->where(fn ($q) => $q->whereNull('u.sewing_run_id')->orWhere('b.origin', 'run_cut'));
    }

    public function cuts(int $actor, array $stages): Collection
    {
        return $this->cutQueue($actor)->whereIn('u.stage_id', $stages)
            ->groupBy('u.stage_id', 'b.variant')->orderByRaw('MIN(u.id)')
            ->selectRaw("u.stage_id, MIN(u.id) AS id, MAX(b.label) AS label, COUNT(*) AS quantity,
                SUM(CASE WHEN b.origin IN ('auto_cut','order_cut') THEN 1 ELSE 0 END) AS for_orders,
                SUM(CASE WHEN b.origin IN ('order_cut','run_cut') THEN 0 ELSE 1 END) AS to_shelf")
            ->get();
    }

    /** The oldest open piece identifies the row and makes repeat submissions stale. */
    private function selectCuts(int $actor, int $stage, array $ids, int $quantity): Collection
    {
        $message = 'تغيّرت أوامر القص. حدّث الصفحة وراجع الكمية المتبقية.';
        WorkshopStock::check(count($ids) === 1 && $quantity > 0, $message);
        $first = (int) reset($ids);
        $queue = $this->cutQueue($actor)->where('u.stage_id', $stage);
        $seed = (clone $queue)->where('u.id', $first)->first(['b.product_id', 'b.variant']);
        WorkshopStock::check((bool) $seed, $message);

        Product::lockForUpdate()->findOrFail($seed->product_id);
        $pieces = $queue->where('b.variant', $seed->variant)->orderBy('u.id')
            ->limit($quantity)->lockForUpdate()->get(['u.*', 'l.order_id']);
        WorkshopStock::check($pieces->first()?->id === $first, $message);
        WorkshopStock::check($pieces->count() === $quantity, 'الكمية المنجزة أكبر من الكمية المطلوبة لهذا الصنف.');

        return $pieces;
    }

    /** Plain and embroidered caps start at different stations and may reach sewing independently. */
    private static function orderJob(object $row): string
    {
        return $row->order_id.'-'.$row->product_id.'-'.$row->entry_stage;
    }

    /** A customer job spans every matching line, even if supplied by several cut batches. */
    private function groups(Collection $pieces): Collection
    {
        $orders = $pieces->where('step', 0)->pluck('order_id')->filter()->unique();
        // A blank stored further along the route waits on its shelf. Count it
        // towards earlier stages, then collect it when the rest of the job arrives.
        $ready = DB::table('workshop_units as u')->join('workshop_lines as l', 'l.id', 'u.line_id')
            ->join('workshop_blank_profiles as bp', 'bp.id', 'u.blank_id')
            ->whereIn('l.order_id', $orders)->where(fn ($q) => $q->whereNull('u.stage_id')->orWhere('u.stock_pick', true))
            ->select('l.work_route->[0]->stage_id as entry_stage')
            ->groupBy('l.order_id', 'l.product_id', 'entry_stage', 'u.stage_id', 'bp.id')
            ->selectRaw('l.order_id, l.product_id, u.stage_id, MAX(CAST(bp.completed AS CHAR)) AS completed, COUNT(*) AS qty')->get()
            ->groupBy(self::orderJob(...));
        $expected = DB::table('workshop_lines')->whereIn('order_id', $orders)
            ->select('work_route->[0]->stage_id as entry_stage')
            ->whereNotNull('work_route')->groupBy('order_id', 'product_id', 'entry_stage')
            ->selectRaw('order_id, product_id, SUM(quantity) AS qty')->get()
            ->mapWithKeys(fn ($line) => [self::orderJob($line) => (int) $line->qty]);

        return $pieces->groupBy(function ($unit) {
            $job = $unit->order_id ? 'order-'.self::orderJob($unit) : 'run-'.$unit->sewing_run_id.'-'.$unit->worker_id;

            return $unit->stage_id.'-'.$job;
        })->filter(function ($group) use ($expected, $ready) {
            $first = $group->first();

            if (! $first->order_id || $group->contains(fn ($unit) => $unit->step > 0)) {
                return true;
            }
            $key = self::orderJob($first);
            $ahead = $ready->get($key, collect())->filter(fn ($row) => ! $row->stage_id ||
                ($row->stage_id !== $first->stage_id && in_array($first->stage_id, json_decode($row->completed, true), true)));

            return $group->count() + $ahead->sum('qty') === $expected->get($key);
        })->keyBy(fn ($group) => $group->first()->id);
    }

    private function claimable(bool $includeWaiting = false): Builder
    {
        // The first cut stays in the automatic quantity queue. Subsequent stock
        // stages are claimed by the worker just like the original sewing runs.
        return $this->active($includeWaiting)->where(fn ($q) => $q->whereNotNull('u.line_id')
            ->orWhere(fn ($run) => $run->whereNotNull('u.sewing_run_id')
                ->where(fn ($step) => $step->where('u.step', '>', 0)->orWhereNull('b.origin')->orWhere('b.origin', '!=', 'run_cut'))));
    }

    public function jobs(int $actor, array $stages): Collection
    {
        $pieces = $this->claimable(includeWaiting: true)->whereIn('u.stage_id', $stages)->whereNull('u.bag_id')
            ->where(fn ($q) => $q->whereNull('u.worker_id')->orWhere('u.worker_id', $actor))
            ->leftJoin('workshop_sewing_runs as r', 'r.id', 'u.sewing_run_id')
            ->leftJoin('workshop_blank_profiles as bp', 'bp.id', 'u.blank_id')
            ->leftJoin('workshop_orders as o', 'o.id', 'l.order_id')
            ->orderBy('u.id')->get(['u.id', 'u.stage_id', 'u.batch_id', 'u.line_id', 'u.worker_id', 'u.step',
                'u.stock_pick', 'u.sewing_run_id', 'u.location_id', 'u.help_id', 'l.order_id', 'b.product_id', 'o.customer',
                'l.work_route->[0]->stage_id as entry_stage', DB::raw('COALESCE(bp.label, r.label, b.label) as label')]);

        return $this->groups($pieces)->sortBy(fn ($group) => $group->first()->order_id ?? $group->first()->id);
    }

    private function authorizeStage(int $actor, int $stage): void
    {
        $this->production->member($actor, $stage);
        WorkshopStock::check(DB::table('production_stages')->where('id', $stage)->where('is_active', true)->exists(),
            'المرحلة غير مفعلة.');
    }

    /** Customer jobs move together. A stock run can be shared by several workers. */
    private function select(int $actor, int $stage, array $ids, bool $finish, ?int $cutQuantity = null, array $amounts = []): Collection
    {
        $this->authorizeStage($actor, $stage);
        if ($cutQuantity !== null) {
            return $this->selectCuts($actor, $stage, $ids, $cutQuantity);
        }
        $seeds = $this->claimable()->whereIn('u.id', $ids)->where('u.stage_id', $stage)
            ->orderBy('u.id')->lockForUpdate()->get(['b.product_id', 'l.order_id', 'u.sewing_run_id']);
        $message = 'تغيّرت الطلبات أو لم تكتمل الكمية. حدّث الصفحة وراجع اختيارك.';
        WorkshopStock::check($seeds->count() === count($ids), $message);
        Product::whereIn('id', $seeds->pluck('product_id')->unique())->orderBy('id')->lockForUpdate()->get();
        $pieces = $this->claimable()->where('u.stage_id', $stage)
            ->where(fn ($q) => $q->whereIn('l.order_id', $seeds->pluck('order_id')->filter())
                ->orWhereIn('u.sewing_run_id', $seeds->pluck('sewing_run_id')->filter()))
            ->orderBy('u.id')->lockForUpdate()->get(['u.*', 'b.product_id', 'l.order_id', 'l.work_route->[0]->stage_id as entry_stage']);
        $jobs = $this->groups($pieces)->only($ids);
        WorkshopStock::check($jobs->count() === count($ids), $message);
        $selected = $jobs->map(function ($group, $id) use ($amounts) {
            if (! isset($amounts[$id])) {
                return $group;
            }
            $qty = (int) $amounts[$id];
            WorkshopStock::check($group->first()->sewing_run_id && ! $group->first()->line_id
                && $qty > 0 && $qty <= $group->count(), 'راجع الكمية. يمكن تقسيم أوامر المخزون فقط.');

            return $group->take($qty);
        })->flatten(1);
        foreach ($selected as $unit) {
            WorkshopStock::check(! $unit->bag_id && $unit->worker_id === ($finish ? $actor : null), $message);
        }

        return $selected;
    }

    public function claim(int $actor, int $stage, array $ids, array $amounts = []): void
    {
        DB::transaction(function () use ($actor, $stage, $ids, $amounts) {
            $pieces = $this->select($actor, $stage, $ids, false, amounts: $amounts);
            DB::table('workshop_units')->whereIntegerInRaw('id', $pieces->pluck('id'))->update(['worker_id' => $actor]);
        }, 3);
    }

    public function help(int $actor, int $stage, int $job, int $line, string $question): void
    {
        DB::transaction(function () use ($actor, $stage, $job, $line, $question) {
            // Hold the same order/product group that would otherwise go into the next bag.
            $pieces = $this->select($actor, $stage, [$job], true);
            $unit = $pieces->firstWhere('line_id', $line);
            WorkshopStock::check((bool) $unit, 'اختر بندًا من هذا الطلب لطلب المساعدة.');
            $this->production->openHelp($unit, $pieces->pluck('id')->all(), $question);
        }, 3);
    }

    /** One destination per bag. Incoming bags are immutable history and never constrain the next selection. */
    public function finish(int $actor, int $stage, array $ids, ?int $shelf = null, ?int $cutQuantity = null, array $amounts = []): array
    {
        return DB::transaction(function () use ($actor, $stage, $ids, $shelf, $cutQuantity, $amounts) {
            $pieces = $this->select($actor, $stage, $ids, true, $cutQuantity, $amounts);
            $batches = DB::table('workshop_batches')->whereIn('id', $pieces->pluck('batch_id')->unique())->get()->keyBy('id');
            $lines = DB::table('workshop_lines')->whereIn('id', $pieces->pluck('line_id')->filter()->unique())
                ->get(['id', 'work_route', 'product_id', 'options', 'configuration', 'label'])->keyBy('id');
            $personal = DB::table('production_stages')->get(['id', 'name_ar', 'code'])
                ->filter(fn ($stage) => WorkshopOrderStages::role($stage))->pluck('id')->all();
            $products = Product::with(['optionGroups.values', 'detailedQuestions'])->whereIn('id', $lines->pluck('product_id'))->get()->keyBy('id');
            $runs = DB::table('workshop_sewing_runs')->whereIn('id', $pieces->pluck('sewing_run_id')->filter()->unique())
                ->pluck('sewing_step', 'id')->map(function ($json) {
                    $steps = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

                    return array_is_list($steps) ? $steps : [$steps]; // Existing single-stage sewing orders.
                });
            $depths = DB::table('workshop_blank_profiles')->whereIn('id', $pieces->pluck('blank_id')->filter()->unique())->pluck('depth', 'id');
            $plain = DB::table('workshop_locations')->where('kind', 'plain')->whereNull('order_id')
                ->when($shelf, fn ($q) => $q->where('id', $shelf))->orderBy('id')->lockForUpdate()->value('id');
            WorkshopStock::check((bool) $plain, 'اختر موقعًا متاحًا للمخزون السادة.');
            $bags = $locations = [];
            $packages = [];
            $worked = 0;
            $shelvedCuts = 0;
            foreach ($pieces->groupBy(fn ($u) => $u->batch_id.'-'.$u->line_id.'-'.$u->sewing_run_id.'-'.$u->blank_id.'-'.$u->step) as $pile) {
                $unit = $pile->first();
                $batch = $batches[$unit->batch_id];
                $line = $unit->line_id;
                $run = $unit->sewing_run_id;
                $route = $line ? json_decode($lines[$line]->work_route, true, flags: JSON_THROW_ON_ERROR) : ($runs->get($run) ?? []);
                $index = $unit->stock_pick ? $depths[$unit->blank_id] - 1 : $unit->step;
                $step = ($line || $run) ? ($route[$index] ?? null) : json_decode($batch->recipe, true, flags: JSON_THROW_ON_ERROR)[0];
                WorkshopStock::check(($step['stage_id'] ?? null) === $stage, 'المرحلة لا تطابق أمر الإنتاج.');
                $next = $route[$index + 1]['stage_id'] ?? null;
                $location = $plain;
                $blankId = $unit->blank_id;
                if ($line && $next) {
                    $bags[$next] ??= DB::table('workshop_bags')->insertGetId([
                        'token' => strtoupper(Str::random(20)), 'created_by' => $actor, 'created_at' => now(),
                        'from_stage' => $stage, 'to_stage' => $next,
                    ]);
                    $packages[$next][$line] = ($packages[$next][$line] ?? 0) + $pile->count();
                } elseif ($line) {
                    if (array_intersect($personal, array_column($route, 'stage_id'))) {
                        $location = $this->production->embroideryLocation($line) ?? $plain;
                    } else {
                        $blankId = WorkshopBlanks::finishedPlain($products[$batch->product_id], $lines[$line], $route);
                    }
                    $locations['طلب #'.$unit->order_id] = $location;
                } elseif ($run && ! $next) {
                    $locations['أمر تجهيز #'.$run] = $plain;
                } elseif (! $run && $batch->origin !== 'order_cut') {
                    $shelvedCuts += $pile->count();
                }
                // Picking a sewn blank only moves the piece. Its original sewing report remains the sole charge.
                if (! $unit->stock_pick) {
                    $worked += $pile->count();
                    $quantity = $pile->count();
                    // Remaining work uses the order's options, even when supplied from stock.
                    $rate = WorkshopPay::rate($actor, $line ? $lines[$line] : $batch, $stage);
                    $materials = $this->stock->materials($step, $quantity, true);
                    DB::table('workshop_reports')->insert([
                        'submission' => (string) Str::uuid(), 'batch_id' => $batch->id, 'stage_id' => $stage,
                        'worker_id' => $actor, 'reported_by' => $actor, 'quantity' => $quantity,
                        'location_id' => $next ? ($unit->location_id ?? $plain) : $location,
                        'unit_ids' => $pile->pluck('id')->toJson(), 'status' => 'approved', 'created_at' => now(),
                        'reviewed_at' => now(), 'rate_fils' => $rate, 'commission_fils' => $rate * $quantity,
                        'materials' => json_encode($materials, JSON_THROW_ON_ERROR),
                    ]);
                }
                $transfer = ! $line && ! $run && $batch->origin === 'order_cut' && count(json_decode($batch->recipe, true)) > 1;
                DB::table('workshop_units')->whereIntegerInRaw('id', $pile->pluck('id'))->update([
                    'stage_id' => $next, 'worker_id' => null, 'bag_id' => $line ? ($bags[$next] ?? null) : null,
                    'blank_id' => $blankId, 'step' => $index + 1, 'stock_pick' => false, 'location_id' => $next || $transfer ? null : $location,
                ]);
            }
            foreach ($packages as $next => $contents) {
                foreach ($contents as $line => $quantity) {
                    DB::table('workshop_bag_lines')->insert(['bag_id' => $bags[$next], 'line_id' => $line, 'quantity' => $quantity]);
                }
            }
            if ($cutQuantity !== null && $shelvedCuts) {
                $spec = $batches->first();
                $locations[$shelvedCuts.' قطعة · '.$spec->label] = $plain;
            }
            // Allocate each combined cut or completed stock run once.
            $stockBatches = $pieces->whereNull('line_id')->pluck('batch_id');
            foreach ($batches->only($stockBatches->all())->pluck('variant')->unique() as $variant) {
                $this->stock->allocate($variant);
            }
            WorkshopOrderStatus::sync($pieces->pluck('order_id')->filter()->unique()->values()->all());

            return ['bags' => array_values($bags), 'locations' => $locations, 'worked' => $worked, 'picked' => $pieces->count() - $worked];
        }, 3);
    }

    public function receive(int $actor, string $code): int
    {
        return DB::transaction(function () use ($actor, $code) {
            $token = preg_replace('/^BB-/', '', strtoupper(trim($code)));
            $bag = DB::table('workshop_bags')->where('token', $token)->lockForUpdate()->first();
            WorkshopStock::check((bool) $bag, 'كود الكيس غير صحيح.');
            $this->authorizeStage($actor, $bag->to_stage);
            WorkshopStock::check(! $bag->received_at, 'تم استلام هذا الكيس مسبقًا.');
            $expected = DB::table('workshop_bag_lines')->where('bag_id', $bag->id)->pluck('quantity', 'line_id');
            $units = $this->active()->where('u.bag_id', $bag->id)->where('u.stage_id', $bag->to_stage)
                ->whereNull('u.worker_id')->orderBy('u.id')->lockForUpdate()->get(['u.id', 'u.line_id']);
            WorkshopStock::check($units->isNotEmpty() && $units->countBy('line_id')->all() == $expected->all(),
                'محتويات الكيس لا تطابق سجل التسليم.');
            DB::table('workshop_units')->whereIntegerInRaw('id', $units->pluck('id'))->update(['bag_id' => null, 'worker_id' => $actor]);
            // The QR only lists the physical contents. The same worker also picks
            // matching blanks already reserved on a shelf at this destination.
            $lines = DB::table('workshop_lines as l')->join('workshop_lines as sent', function ($join) {
                $join->on('sent.order_id', 'l.order_id')->on('sent.product_id', 'l.product_id')
                    ->on('sent.work_route->[0]->stage_id', 'l.work_route->[0]->stage_id');
            })->whereIn('sent.id', $expected->keys())->select('l.id');
            DB::table('workshop_units')->whereIn('line_id', $lines)->where('stage_id', $bag->to_stage)
                ->where('stock_pick', true)->whereNull('worker_id')->whereNull('bag_id')->whereNull('picked_at')
                ->whereNull('withdrawal_id')->update(['worker_id' => $actor]);
            DB::table('workshop_bags')->where('id', $bag->id)->update(['received_by' => $actor, 'received_at' => now()]);

            return $bag->id;
        }, 3);
    }
}
