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
            ->whereNull('u.line_id')->whereNull('u.sewing_run_id');
    }

    public function cuts(int $actor, array $stages): Collection
    {
        return $this->cutQueue($actor)->whereIn('u.stage_id', $stages)
            ->groupBy('u.stage_id', 'b.variant')->orderByRaw('MIN(u.id)')
            ->selectRaw("u.stage_id, MIN(u.id) AS id, MAX(b.label) AS label, COUNT(*) AS quantity,
                SUM(CASE WHEN b.origin = 'auto_cut' THEN 1 ELSE 0 END) AS for_orders")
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

    /** A customer job spans every matching line, even if supplied by several cut batches. */
    private function groups(Collection $pieces): Collection
    {
        $orders = $pieces->where('step', 0)->pluck('order_id')->filter()->unique();
        $ready = DB::table('workshop_units as u')->join('workshop_lines as l', 'l.id', 'u.line_id')
            ->whereIn('l.order_id', $orders)->whereNotNull('u.blank_id')->whereNull('u.stage_id')
            ->groupBy('l.order_id', 'l.product_id')->selectRaw('l.order_id, l.product_id, COUNT(*) AS qty')->get()
            ->mapWithKeys(fn ($line) => [$line->order_id.'-'.$line->product_id => (int) $line->qty]);
        $expected = DB::table('workshop_lines')->whereIn('order_id', $orders)
            ->whereNotNull('work_route')->groupBy('order_id', 'product_id')
            ->selectRaw('order_id, product_id, SUM(quantity) AS qty')->get()
            ->mapWithKeys(fn ($line) => [$line->order_id.'-'.$line->product_id => (int) $line->qty]);

        return $pieces->groupBy(function ($unit) {
            $job = $unit->order_id ? 'order-'.$unit->order_id.'-'.$unit->product_id : 'run-'.$unit->sewing_run_id;

            return $unit->stage_id.'-'.$job;
        })->filter(function ($group) use ($expected, $ready) {
            $first = $group->first();

            return ! $first->order_id || $first->step > 0
                || $group->count() + $ready->get($first->order_id.'-'.$first->product_id, 0) === $expected->get($first->order_id.'-'.$first->product_id);
        })->keyBy(fn ($group) => $group->first()->id);
    }

    public function jobs(int $actor, array $stages): Collection
    {
        $pieces = $this->active(includeWaiting: true)->whereIn('u.stage_id', $stages)->whereNull('u.bag_id')
            ->where(fn ($q) => $q->whereNotNull('u.line_id')->orWhereNotNull('u.sewing_run_id'))
            ->where(fn ($q) => $q->whereNull('u.worker_id')->orWhere('u.worker_id', $actor))
            ->leftJoin('workshop_sewing_runs as r', 'r.id', 'u.sewing_run_id')
            ->leftJoin('workshop_blank_profiles as bp', 'bp.id', 'u.blank_id')
            ->leftJoin('workshop_orders as o', 'o.id', 'l.order_id')
            ->orderBy('u.id')->get(['u.id', 'u.stage_id', 'u.batch_id', 'u.line_id', 'u.worker_id', 'u.step',
                'u.stock_pick', 'u.sewing_run_id', 'u.location_id', 'u.help_id', 'l.order_id', 'b.product_id', 'o.customer',
                DB::raw('COALESCE(bp.label, r.label, b.label) as label')]);

        return $this->groups($pieces)->sortBy(fn ($group) => $group->first()->order_id ?? $group->first()->id);
    }

    private function authorizeStage(int $actor, int $stage): void
    {
        $this->production->member($actor, $stage);
        WorkshopStock::check(DB::table('production_stages')->where('id', $stage)->where('is_active', true)->exists(),
            'المرحلة غير مفعلة.');
    }

    /** Customer orders and seasonal sewing must still move as whole jobs. */
    private function select(int $actor, int $stage, array $ids, bool $finish, ?int $cutQuantity = null): Collection
    {
        $this->authorizeStage($actor, $stage);
        if ($cutQuantity !== null) {
            return $this->selectCuts($actor, $stage, $ids, $cutQuantity);
        }
        $seeds = $this->active()->whereIn('u.id', $ids)->where('u.stage_id', $stage)
            ->where(fn ($q) => $q->whereNotNull('u.line_id')->orWhereNotNull('u.sewing_run_id'))
            ->orderBy('u.id')->lockForUpdate()->get(['b.product_id', 'l.order_id', 'u.sewing_run_id']);
        $message = 'تغيّرت الطلبات أو لم تكتمل الكمية. حدّث الصفحة وراجع اختيارك.';
        WorkshopStock::check($seeds->count() === count($ids), $message);
        Product::whereIn('id', $seeds->pluck('product_id')->unique())->orderBy('id')->lockForUpdate()->get();
        $pieces = $this->active()->where('u.stage_id', $stage)
            ->where(fn ($q) => $q->whereIn('l.order_id', $seeds->pluck('order_id')->filter())
                ->orWhereIn('u.sewing_run_id', $seeds->pluck('sewing_run_id')->filter()))
            ->orderBy('u.id')->lockForUpdate()->get(['u.*', 'b.product_id', 'l.order_id']);
        $jobs = $this->groups($pieces)->only($ids);
        WorkshopStock::check($jobs->count() === count($ids), $message);
        $selected = $jobs->flatten(1);
        foreach ($selected as $unit) {
            WorkshopStock::check(! $unit->bag_id && $unit->worker_id === ($finish ? $actor : null), $message);
        }

        return $selected;
    }

    public function claim(int $actor, int $stage, array $ids): void
    {
        DB::transaction(function () use ($actor, $stage, $ids) {
            $pieces = $this->select($actor, $stage, $ids, false);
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
    public function finish(int $actor, int $stage, array $ids, ?int $shelf = null, ?int $cutQuantity = null): array
    {
        return DB::transaction(function () use ($actor, $stage, $ids, $shelf, $cutQuantity) {
            $pieces = $this->select($actor, $stage, $ids, true, $cutQuantity);
            $batches = DB::table('workshop_batches')->whereIn('id', $pieces->pluck('batch_id')->unique())->get()->keyBy('id');
            $lines = DB::table('workshop_lines')->whereIn('id', $pieces->pluck('line_id')->filter()->unique())
                ->get(['id', 'work_route', 'product_id', 'options'])->keyBy('id');
            $runs = DB::table('workshop_sewing_runs')->whereIn('id', $pieces->pluck('sewing_run_id')->filter()->unique())->pluck('sewing_step', 'id');
            $depths = DB::table('workshop_blank_profiles')->whereIn('id', $pieces->pluck('blank_id')->filter()->unique())->pluck('depth', 'id');
            $plain = DB::table('workshop_locations')->where('kind', 'plain')->whereNull('order_id')
                ->when($shelf, fn ($q) => $q->where('id', $shelf))->orderBy('id')->lockForUpdate()->value('id');
            WorkshopStock::check((bool) $plain, 'اختر موقعًا متاحًا للمخزون السادة.');
            $bags = $locations = [];
            $packages = [];
            $worked = 0;
            foreach ($pieces->groupBy(fn ($u) => $u->batch_id.'-'.$u->line_id.'-'.$u->sewing_run_id.'-'.$u->blank_id.'-'.$u->step) as $pile) {
                $unit = $pile->first();
                $batch = $batches[$unit->batch_id];
                $line = $unit->line_id;
                $run = $unit->sewing_run_id;
                $route = $line ? json_decode($lines[$line]->work_route, true, flags: JSON_THROW_ON_ERROR) : [];
                $index = $unit->stock_pick ? $depths[$unit->blank_id] - 1 : $unit->step;
                $step = match (true) {
                    (bool) $line => $route[$index] ?? null,
                    (bool) $run => json_decode($runs[$run], true, flags: JSON_THROW_ON_ERROR),
                    default => json_decode($batch->recipe, true, flags: JSON_THROW_ON_ERROR)[0],
                };
                WorkshopStock::check(($step['stage_id'] ?? null) === $stage, 'المرحلة لا تطابق أمر الإنتاج.');
                $next = $route[$index + 1]['stage_id'] ?? null;
                $location = $plain;
                if ($next) {
                    $bags[$next] ??= DB::table('workshop_bags')->insertGetId([
                        'token' => strtoupper(Str::random(20)), 'created_by' => $actor, 'created_at' => now(),
                        'from_stage' => $stage, 'to_stage' => $next,
                    ]);
                    $packages[$next][$line] = ($packages[$next][$line] ?? 0) + $pile->count();
                } elseif ($line) {
                    $location = $this->production->embroideryLocation($line) ?? $plain;
                    $locations['طلب #'.$unit->order_id] = $location;
                } elseif ($run) {
                    $locations['أمر خياطة #'.$run] = $plain;
                }
                // Picking a sewn blank only moves the piece. Its original sewing report remains the sole charge.
                if (! $unit->stock_pick) {
                    $worked += $pile->count();
                    $quantity = $pile->count();
                    // A plain cap can now have an embroidered order's rate for the remaining work.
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
                DB::table('workshop_units')->whereIntegerInRaw('id', $pile->pluck('id'))->update([
                    'stage_id' => $next, 'worker_id' => null, 'bag_id' => $bags[$next] ?? null,
                    'step' => $index + 1, 'stock_pick' => false, 'location_id' => $next ? null : $location,
                ]);
            }
            foreach ($packages as $next => $contents) {
                foreach ($contents as $line => $quantity) {
                    DB::table('workshop_bag_lines')->insert(['bag_id' => $bags[$next], 'line_id' => $line, 'quantity' => $quantity]);
                }
            }
            if ($cutQuantity !== null) {
                // Keep costs per source batch, then allocate the combined cut once.
                $spec = $batches->first();
                $locations[$cutQuantity.' قطعة · '.$spec->label] = $plain;
                $this->stock->allocate($spec->variant);
            }
            // Orders may have arrived while the tailor was making seasonal stock.
            $finishedRuns = $pieces->whereNull('line_id')->whereNotNull('sewing_run_id')->pluck('batch_id');
            foreach ($batches->only($finishedRuns->all())->pluck('variant')->unique() as $variant) {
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
            DB::table('workshop_bags')->where('id', $bag->id)->update(['received_by' => $actor, 'received_at' => now()]);

            return $bag->id;
        }, 3);
    }
}
