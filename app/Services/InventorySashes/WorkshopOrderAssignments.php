<?php

namespace App\Services\InventorySashes;

use App\Models\InventorySashes\Product;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class WorkshopOrderAssignments
{
    public function __construct(private WorkshopProduction $production) {}

    /** Only resolve the worker when a reserved piece enters that specific stage. */
    public static function workersForLines(array $lines): array
    {
        if (! $lines) {
            return [];
        }
        $rows = DB::table('workshop_lines as l')
            ->join('workshop_order_assignments as a', 'a.order_id', 'l.order_id')
            ->join('workshop_staff as staff', 'staff.user_id', 'a.worker_id')
            ->join('production_stages as stage', 'stage.id', 'a.stage_id')
            ->whereIn('l.id', $lines)->where('staff.active', true)->where('stage.is_active', true)
            ->lockForUpdate()->get(['l.id', 'a.stage_id', 'a.worker_id']);
        $workers = [];
        foreach ($rows as $row) {
            $workers[$row->id][$row->stage_id] = $row->worker_id;
        }

        return $workers;
    }

    public static function workerForStage(?int $line, ?int $stage): ?int
    {
        if (! $line || ! $stage) {
            return null;
        }

        return self::workersForLines([$line])[$line][$stage] ?? null;
    }

    public function form(int $order, Collection $stages, Collection $units): Collection
    {
        if ($stages->isEmpty()) {
            return collect();
        }
        $members = DB::table('stage_users as m')->join('workshop_staff as p', 'm.user_id', 'p.user_id')
            ->join('users as w', 'm.user_id', 'w.id')->where('p.active', true)->whereIn('m.stage_id', $stages->keys())
            ->orderBy('w.name')->get(['m.stage_id', 'w.name', 'w.id'])->groupBy('stage_id');
        $saved = DB::table('workshop_order_assignments')->where('order_id', $order)->pluck('worker_id', 'stage_id');

        return $stages->map(function ($role, $id) use ($members, $saved, $units) {
            $workers = $members->get($id, collect());
            $current = $units->where('stage_id', $id)->whereNull('report_id')->whereNull('help_id')
                ->pluck('worker_id')->filter()->unique();
            $selected = $saved->get($id);

            return ['role' => $role, 'workers' => $workers, 'selected' => $selected,
                'otherWorkers' => $workers->whereIn('id', $current)->where('id', '!=', $selected)->pluck('name')];
        });
    }

    public function save(int $id, array $choices): void
    {
        $products = DB::table('workshop_lines')->where('order_id', $id)->pluck('product_id');
        DB::transaction(function () use ($id, $choices, $products) {
            // Same lock order as order edits, reservations and stage approvals.
            Product::whereIn('id', $products)->orderBy('id')->lockForUpdate()->get();
            $order = DB::table('workshop_orders')->lockForUpdate()->find($id);
            abort_unless($order, 404);
            WorkshopStock::check(! $order->dispatched_at, 'خرج الطلب للتوصيل ولا يمكن تغيير التوزيع.');
            $lines = DB::table('workshop_lines')->where('order_id', $id)->lockForUpdate()->get();
            $pieces = DB::table('workshop_units')->where('self_service', false)->whereIn('line_id', $lines->pluck('id'));
            $units = (clone $pieces)->orderBy('id')->lockForUpdate()->get();
            $stages = (new WorkshopOrderStages($lines, $units))->remaining;
            $saved = DB::table('workshop_order_assignments')->where('order_id', $id)->lockForUpdate()->pluck('worker_id', 'stage_id');
            foreach ($choices as $stage => $choice) {
                WorkshopStock::check(is_int($stage) && $stages->has($stage), 'المرحلة غير متاحة لهذا الطلب. حدّث الصفحة وراجع التوزيع.');
                $worker = $choice === null ? null : (int) $choice;
                if ($worker) {
                    $this->production->member($worker, $stage);
                }
                $previous = $saved->get($stage);
                if ($previous === $worker) {
                    continue;
                }
                $key = ['order_id' => $id, 'stage_id' => $stage];
                $open = (clone $pieces)->where('stage_id', $stage)->whereNull('report_id')->whereNull('help_id')
                    ->whereNull('picked_at')->whereNull('withdrawal_id');
                if ($worker) {
                    DB::table('workshop_order_assignments')->updateOrInsert($key, ['worker_id' => $worker]);
                } else {
                    DB::table('workshop_order_assignments')->where($key)->delete();
                    $open->where('worker_id', $previous);
                }
                $open->update(['worker_id' => $worker]);
            }
        }, 3);
    }
}
