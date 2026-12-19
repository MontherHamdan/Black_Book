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
        $query = DB::table('workshop_units')->where('batch_id', $batch->id)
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
            ->whereNull('u.worker_id')->whereNull('u.report_id')->whereNull('u.help_id')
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

            return $id;
        }, 3);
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
            $query = DB::table('workshop_units')->where('report_id', $id);
            $units = (clone $query)->orderBy('id')->lockForUpdate()->get();
            WorkshopStock::check($units->count() === $report->quantity && $units->pluck('id')->all() === json_decode($report->unit_ids, true),
                'تغيّرت الكمية قبل الاعتماد.');
            $decision = ['reviewed_by' => $actor->id, 'reviewed_at' => now(), 'status' => $approve ? 'approved' : 'rejected'];
            if (! $approve) {
                $query->update(['report_id' => null]);
            } else {
                $unit = $units->first();
                $this->member($report->worker_id, $report->stage_id);
                $this->location($report->location_id, $unit);
                $recipe = json_decode($batch->recipe, true, flags: JSON_THROW_ON_ERROR);
                $step = $recipe[$unit->step];
                WorkshopStock::check($step['stage_id'] === $report->stage_id, 'المرحلة لا تطابق مسار الإنتاج.');
                $rate = WorkshopPay::rate($report->worker_id, $batch, $report->stage_id);
                $materials = $this->stock->materials($step, $report->quantity, true);
                $decision += ['rate_fils' => $rate, 'commission_fils' => $rate * $report->quantity, 'materials' => json_encode($materials)];
                $next = $unit->step + 1;
                $blank = ! $unit->line_id && $next === $batch->stock_steps;
                $query->update(['report_id' => null, 'worker_id' => null, 'location_id' => $report->location_id,
                    'step' => $next, 'stage_id' => $blank ? null : ($recipe[$next]['stage_id'] ?? null)]);
                if ($blank) {
                    $this->stock->allocate($batch->variant);
                }
            }
            DB::table('workshop_reports')->where('id', $id)->update($decision);
        }, 3);
    }

    public function help(array $input, int $actor): void
    {
        DB::transaction(function () use ($input, $actor) {
            [$batch, $unit, $ids] = $this->pile($input, $actor, false);
            $this->member($actor, $unit->stage_id);
            $ticket = DB::table('workshop_help')->insertGetId(['worker_id' => $actor, 'batch_id' => $batch->id,
                'stage_id' => $unit->stage_id, 'line_id' => $unit->line_id, 'question' => $input['question'],
                'unit_ids' => json_encode($ids), 'created_at' => now()]);
            DB::table('workshop_units')->whereIn('id', $ids)->update(['help_id' => $ticket]);
        });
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
