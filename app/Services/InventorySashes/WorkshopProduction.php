<?php

namespace App\Services\InventorySashes;

use App\Models\InventorySashes\Product;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class WorkshopProduction
{
    public function __construct(private WorkshopStock $stock) {}

    public function member(int $user, int $stage): void
    {
        WorkshopPay::employee($user);
        WorkshopStock::check(DB::table('stage_users')->where('stage_id', $stage)->where('user_id', $user)->lockForUpdate()->exists(),
            'الموظف غير مسجّل في هذه المرحلة.');
    }

    /** Select from the same pile, never from another person's allocation. Personal work is one piece at a time. */
    private function pile(array $input, int $actor, bool $manager): array
    {
        $batch = DB::table('workshop_batches')->where('id', $input['batch_id'])->lockForUpdate()->first();
        abort_unless($batch, 404);
        $query = DB::table('workshop_units')->where('self_service', false)->where('batch_id', $batch->id)
            ->where('stage_id', $input['stage_id'])->whereNull('report_id')->whereNull('help_id');
        if (! empty($input['unit_id'])) {
            $unit = (clone $query)->where('id', $input['unit_id'])->lockForUpdate()->first();
            WorkshopStock::check((bool) $unit, 'تغيّرت حالة القطعة، حدّث الصفحة.');
            if (! $manager) {
                abort_unless($unit->worker_id === $actor, 403);
            }
            $query->where('worker_id', $unit->worker_id)->where('location_id', $unit->location_id);
            if ($unit->line_id) {
                $query->where('id', $unit->id);
            }
        } else {
            // An employee can declare unallocated stock work by batch number, without seeing peers' tasks.
            $query->whereNull('worker_id')->whereNull('line_id');
        }
        $units = $query->orderBy('id')->limit((int) $input['quantity'])->lockForUpdate()->get();
        WorkshopStock::check($units->count() === (int) $input['quantity'], 'الكمية المطلوبة أكبر من المتاح في هذه المرحلة.');
        WorkshopStock::check($units->pluck('location_id')->unique()->count() === 1, 'سجّل كل رف على حدة.');

        return [$batch, $units->first(), $units->pluck('id')->all()];
    }

    public function assign(array $input, int $actor): void
    {
        DB::transaction(function () use ($input, $actor) {
            [, $unit, $ids] = $this->pile($input, $actor, true);
            $worker = $input['worker_id'] ?? null;
            if ($worker) {
                $this->member($worker, $unit->stage_id);
            }
            DB::table('workshop_units')->whereIn('id', $ids)->update(['worker_id' => $worker]);
        }, 3);
    }

    private function unassigned(int $stage, string $variant): Builder
    {
        return DB::table('workshop_units as u')->join('workshop_batches as b', 'b.id', 'u.batch_id')
            ->where('b.variant', $variant)->where('u.stage_id', $stage)
            ->where('u.self_service', false)->whereNull('u.worker_id')->whereNull('u.report_id')->whereNull('u.help_id')
            ->orderBy('u.line_id')->orderBy('u.id');
    }

    public static function queueSnapshot(array $ids): string
    {
        return hash('sha256', implode(',', $ids));
    }

    /** Divide this stage and variant's free pieces in queue order, across all pages. */
    public function assignSplit(int $stage, string $variant, string $snapshot, array $allocations): int
    {
        WorkshopStock::check(count($allocations) > 0, 'اكتب كمية لموظف واحد على الأقل.');

        return DB::transaction(function () use ($stage, $variant, $snapshot, $allocations) {
            foreach ($allocations as $worker => $quantity) {
                WorkshopStock::check(is_int($worker) && $worker > 0 && $quantity > 0, 'تحقق من الموظف والكمية.');
                $this->member($worker, $stage);
            }
            $ids = $this->unassigned($stage, $variant)->lockForUpdate()->pluck('u.id')->all();
            WorkshopStock::check(self::queueSnapshot($ids) === $snapshot, 'تغيّرت القطع المتاحة. راجع الكمية الجديدة وأعد التوزيع.');
            WorkshopStock::check(array_sum($allocations) <= count($ids), 'مجموع الحصص أكبر من الكمية المتاحة للتوزيع.');

            $offset = 0;
            foreach ($allocations as $worker => $quantity) {
                DB::table('workshop_units')->whereIntegerInRaw('id', array_slice($ids, $offset, $quantity))
                    ->update(['worker_id' => $worker]);
                $offset += $quantity;
            }

            return count($ids) - $offset;
        }, 3);
    }

    public function assignNext(array $input): void
    {
        DB::transaction(function () use ($input) {
            $this->member($input['worker_id'], $input['stage_id']);
            $ids = $this->unassigned($input['stage_id'], $input['variant'])
                ->whereNotNull('u.line_id')->limit((int) $input['quantity'])->lockForUpdate()->pluck('u.id');
            WorkshopStock::check($ids->count() === (int) $input['quantity'], 'عدد القطع غير الموزّعة أقل من الكمية المطلوبة.');
            DB::table('workshop_units')->whereIn('id', $ids)->update(['worker_id' => $input['worker_id']]);
        }, 3);
    }

    private function location(int $id, object $unit): void
    {
        $place = DB::table('workshop_locations')->where('id', $id)->lockForUpdate()->first();
        $order = $unit->line_id ? DB::table('workshop_lines')->where('id', $unit->line_id)->value('order_id') : null;
        WorkshopStock::check($place && ($place->order_id === null || $place->order_id === $order)
            && ($order || $place->kind === 'plain'), 'اختر رفًا للسادة أو رفًا متاحًا لنفس الطلب.');
    }

    public function report(array $input, User $actor, bool $manager): int
    {
        return DB::transaction(function () use ($input, $actor, $manager) {
            if ($id = DB::table('workshop_reports')->where('submission', $input['submission'])->lockForUpdate()->value('id')) {
                return $id;
            }
            [$batch, $unit, $ids] = $this->pile($input, $actor->id, $manager);
            $worker = $manager ? ($unit->worker_id ?? $input['worker_id'] ?? $actor->id) : $actor->id;
            $this->member($worker, $unit->stage_id);
            $this->location($input['location_id'], $unit);
            $id = DB::table('workshop_reports')->insertGetId([
                'submission' => $input['submission'], 'batch_id' => $batch->id, 'stage_id' => $unit->stage_id,
                'worker_id' => $worker, 'reported_by' => $actor->id, 'quantity' => count($ids),
                'unit_ids' => json_encode($ids), 'location_id' => $input['location_id'], 'created_at' => now(),
            ]);
            DB::table('workshop_units')->whereIn('id', $ids)->update(['report_id' => $id, 'worker_id' => $worker]);
            if ($unit->line_id) {
                // Supervisors explicitly choose a destination. The employee form only knows the source shelf.
                $this->forwardPlanning($id, automaticLocation: ! $manager);
            }

            return $id;
        }, 3);
    }

    /** A dedicated order location takes precedence over the shared shelf for the customer's initial. */
    public function embroideryLocation(int $line): ?int
    {
        $order = DB::table('workshop_lines as l')->join('workshop_orders as o', 'o.id', 'l.order_id')
            ->where('l.id', $line)->first(['o.id', 'o.customer']);
        if (! $order) {
            return null;
        }

        preg_match('/\p{L}/u', str_replace('ـ', '', $order->customer), $match);
        $initial = $match[0] ?? '';
        $letters = match ($initial) {
            'ا', 'أ', 'إ', 'آ', 'ٱ' => ['أ', 'ا', 'إ', 'آ', 'ٱ'],
            'ى', 'ئ' => ['ي'],
            'ؤ' => ['و'],
            'ة' => ['ه'],
            '' => [],
            default => [$initial],
        };

        return DB::table('workshop_locations')->where('order_id', $order->id)
            ->orWhere(fn ($q) => $q->whereNull('order_id')->where('kind', 'embroidered')->whereIn('shelf', $letters))
            ->orderByRaw('order_id IS NULL')->orderBy('id')->value('id');
    }

    /** Also safe to run once for a planning report submitted before immediate handoffs. */
    public function forwardPlanning(int $id, bool $automaticLocation = true): bool
    {
        return DB::transaction(function () use ($id, $automaticLocation) {
            $unit = DB::table('workshop_reports as r')
                ->join('workshop_units as u', 'u.report_id', 'r.id')
                ->join('workshop_batches as b', 'b.id', 'r.batch_id')
                ->where('r.id', $id)->where('r.status', 'pending')->whereNull('r.forwarded_at')
                ->where('r.quantity', 1)->whereNotNull('u.line_id')->whereNull('u.help_id')
                ->whereColumn('u.batch_id', 'r.batch_id')->whereColumn('u.stage_id', 'r.stage_id')
                ->lockForUpdate()->first(['u.id', 'u.line_id', 'u.step', 'u.stage_id', 'r.unit_ids', 'r.location_id', 'b.recipe']);
            if (! $unit) {
                return false;
            }
            $recipe = json_decode($unit->recipe, true, flags: JSON_THROW_ON_ERROR);
            $next = $recipe[$unit->step + 1]['stage_id'] ?? null;
            if (! $next || ! WorkshopOrderStages::isPlanningToEmbroidery($unit->stage_id, $next)) {
                return false;
            }
            WorkshopStock::check(($recipe[$unit->step]['stage_id'] ?? null) === $unit->stage_id
                && json_decode($unit->unit_ids, true) === [$unit->id], 'تغيّرت القطعة قبل نقلها إلى التطريز.');
            $location = $automaticLocation ? $this->embroideryLocation($unit->line_id) ?? $unit->location_id : $unit->location_id;
            $this->location($location, $unit);
            $this->move(DB::table('workshop_units')->where('id', $unit->id), $unit, $next, $location);
            DB::table('workshop_reports')->where('id', $id)->update(['forwarded_at' => now(), 'location_id' => $location]);

            return true;
        }, 3);
    }

    private function move(Builder $pieces, object $unit, ?int $stage, int $location): void
    {
        $pieces->update([
            'report_id' => null, 'worker_id' => WorkshopOrderAssignments::workerForStage($unit->line_id, $stage),
            'location_id' => $location, 'step' => $unit->step + 1, 'stage_id' => $stage,
        ]);
    }

    public function review(int $id, User $actor, bool $approve): void
    {
        abort_unless($actor->isAdmin(), 403);
        DB::transaction(function () use ($id, $actor, $approve) {
            $report = DB::table('workshop_reports')->where('id', $id)->lockForUpdate()->first();
            abort_unless($report, 404);
            WorkshopStock::check($report->status === 'pending', 'سبق اتخاذ قرار بهذا الإنجاز.');
            $batch = DB::table('workshop_batches')->where('id', $report->batch_id)->lockForUpdate()->first();
            Product::lockForUpdate()->findOrFail($batch->product_id);
            // A forwarded piece may already have another worker, report or location.
            // Only the original report and its accounting are still up for review.
            if (! $report->forwarded_at) {
                $query = DB::table('workshop_units')->where('report_id', $id);
                $units = (clone $query)->orderBy('id')->lockForUpdate()->get();
                WorkshopStock::check($units->count() === $report->quantity && $units->pluck('id')->all() === json_decode($report->unit_ids, true),
                    'تغيّرت الكمية قبل الاعتماد.');
                $unit = $units->first();
            }
            $decision = ['reviewed_by' => $actor->id, 'reviewed_at' => now(), 'status' => $approve ? 'approved' : 'rejected'];
            if (! $approve && ! $report->forwarded_at) {
                $query->update(['report_id' => null]);
            } elseif ($approve) {
                $this->member($report->worker_id, $report->stage_id);
                $recipe = json_decode($batch->recipe, true, flags: JSON_THROW_ON_ERROR);
                $step = $report->forwarded_at
                    ? (array_column($recipe, null, 'stage_id')[$report->stage_id] ?? null)
                    : ($recipe[$unit->step] ?? null);
                WorkshopStock::check(($step['stage_id'] ?? null) === $report->stage_id, 'المرحلة لا تطابق مسار الإنتاج.');
                $rate = WorkshopPay::rate($report->worker_id, $batch, $report->stage_id);
                $materials = $this->stock->materials($step, $report->quantity, true);
                $decision += ['rate_fils' => $rate, 'commission_fils' => $rate * $report->quantity, 'materials' => json_encode($materials)];
                if (! $report->forwarded_at) {
                    $this->location($report->location_id, $unit);
                    $next = $unit->step + 1;
                    $blank = ! $unit->line_id && $next === $batch->stock_steps;
                    $this->move($query, $unit, $blank ? null : ($recipe[$next]['stage_id'] ?? null), $report->location_id);
                    if ($blank) {
                        $this->stock->allocate($batch->variant);
                    } elseif ($unit->line_id && ! isset($recipe[$next])) {
                        $order = DB::table('workshop_lines')->where('id', $unit->line_id)->value('order_id');
                        WorkshopOrderStatus::sync([$order]);
                    }
                }
            }
            DB::table('workshop_reports')->where('id', $id)->update($decision);
        }, 3);
    }

    public function help(array $input, int $actor): void
    {
        DB::transaction(function () use ($input, $actor) {
            [, $unit, $ids] = $this->pile($input, $actor, false);
            $this->member($actor, $unit->stage_id);
            $this->openHelp($unit, $ids, $input['question']);
        });
    }

    /** The caller locks the worker's full selection. Corrections apply to the queried line only. */
    public function openHelp(object $unit, array $ids, string $question): void
    {
        $ticket = DB::table('workshop_help')->insertGetId(['worker_id' => $unit->worker_id, 'batch_id' => $unit->batch_id,
            'stage_id' => $unit->stage_id, 'line_id' => $unit->line_id, 'question' => $question,
            'unit_ids' => json_encode($ids), 'created_at' => now()]);
        DB::table('workshop_units')->whereIntegerInRaw('id', $ids)->update(['help_id' => $ticket]);
    }

    public function answer(int $id, array $input, int $actor): void
    {
        DB::transaction(function () use ($id, $input, $actor) {
            $ticket = DB::table('workshop_help')->where('id', $id)->lockForUpdate()->first();
            abort_unless($ticket, 404);
            WorkshopStock::check(! $ticket->answered_at, 'سبق الرد على هذا الطلب.');
            DB::table('workshop_help')->where('id', $id)->update([
                'answer' => $input['answer'], 'answered_by' => $actor, 'answered_at' => now(),
            ]);
            if ($ticket->line_id && filled($input['correction'] ?? null)) {
                $line = DB::table('workshop_lines')->where('id', $ticket->line_id)->lockForUpdate()->first();
                DB::table('workshop_lines')->where('id', $line->id)->update([
                    'details' => trim($line->details."\nتصحيح المتابعة • ".$input['correction']),
                ]);
            }
            DB::table('workshop_units')->where('help_id', $ticket->id)->update(['help_id' => null]);
        });
    }
}
