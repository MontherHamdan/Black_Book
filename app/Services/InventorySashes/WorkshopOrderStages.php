<?php

namespace App\Services\InventorySashes;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class WorkshopOrderStages
{
    public readonly Collection $remaining;

    private array $embroideredBatches = [];

    private array $embroideredLines = [];

    public static function assembly(object $stage): bool
    {
        return in_array(strtoupper($stage->code), ['DEMO-PACK', 'PACK', 'ASSEMBLY', 'COLLECT'], true)
            || preg_match('/^(?:مرحلة\s+)?(?:ال)?تجميع\b/u', trim($stage->name_ar)) === 1;
    }

    public static function role(object $stage): ?string
    {
        $code = strtoupper($stage->code);

        return match (true) {
            in_array($code, ['DEMO-PLAN', 'PLAN', 'PLANNING'], true),
            preg_match('/^(?:مرحلة\s+)?(?:ال)?تخطيط\b/u', trim($stage->name_ar)) === 1 => 'التخطيط',
            in_array($code, ['DEMO-EMBROIDERY', 'EMBROIDERY'], true),
            preg_match('/^(?:مرحلة\s+)?(?:ال)?تطريز\b/u', trim($stage->name_ar)) === 1 => 'التطريز',
            default => null,
        };
    }

    public static function isPlanningToEmbroidery(int $current, int $next): bool
    {
        $roles = DB::table('production_stages')->where('is_active', true)->whereIn('id', [$current, $next])
            ->get(['id', 'code', 'name_ar'])->mapWithKeys(fn ($stage) => [$stage->id => self::role($stage)]);

        return $roles->get($current) === 'التخطيط' && $roles->get($next) === 'التطريز';
    }

    /** Reserved pieces keep their batch route. Only outstanding quantities use the current product setup. */
    public function __construct(Collection $lines, Collection $units)
    {
        $catalog = DB::table('production_stages')->get(['id', 'code', 'name_ar', 'is_active']);
        $roles = $catalog->mapWithKeys(fn ($stage) => [$stage->id => self::role($stage)])->filter();
        $stages = $roles->only($catalog->where('is_active', true)->pluck('id')->all());
        $embroidery = $roles->filter(fn ($role) => $role === 'التطريز')->keys()->all();
        $routes = DB::table('workshop_batches')->whereIn('id', $units->pluck('batch_id')->unique())
            ->pluck('recipe', 'id')->map(fn ($recipe) => array_column(json_decode($recipe, true), 'stage_id'));
        foreach ($routes as $batch => $route) {
            $this->embroideredBatches[$batch] = (bool) array_intersect($route, $embroidery);
        }

        foreach ($lines->whereNotNull('work_route') as $line) {
            $this->embroideredLines[$line->id] = (bool) array_intersect(
                array_column(json_decode($line->work_route, true), 'stage_id'), $embroidery
            );
        }
        $remaining = [];
        foreach ($units as $unit) {
            if ($unit->self_service || ! $unit->stage_id || $unit->picked_at || $unit->withdrawal_id) {
                continue;
            }
            $start = $unit->step + (int) ($unit->report_id || $unit->help_id);
            foreach (array_slice($routes[$unit->batch_id], $start) as $stage) {
                $remaining[$stage] = true;
            }
        }

        $reserved = $units->countBy('line_id');
        $waiting = $lines->whereNull('work_route')->filter(fn ($line) => $line->quantity > $reserved->get($line->id, 0));
        if ($waiting->isNotEmpty()) {
            $steps = DB::table('product_stages as ps')->join('production_stages as s', 's.id', 'ps.stage_id')
                ->leftJoin('workshop_conditions as c', fn ($join) => $join->on('c.product_id', 'ps.product_id')->on('c.stage_id', 'ps.stage_id'))
                ->whereIn('ps.product_id', $waiting->pluck('product_id'))->where('s.per_order', true)
                ->whereIn('ps.stage_id', $stages->keys())
                ->get(['ps.product_id', 'ps.stage_id', 'c.group_id', 'c.option_id'])->groupBy('product_id');
            foreach ($waiting as $line) {
                $choices = json_decode($line->options, true);
                foreach ($steps->get($line->product_id, []) as $step) {
                    if (! $step->group_id || ($choices[$step->group_id] ?? null) === $step->option_id) {
                        $remaining[$step->stage_id] = true;
                        if (in_array($step->stage_id, $embroidery, true)) {
                            $this->embroideredLines[$line->id] = true;
                        }
                    }
                }
            }
        }

        $this->remaining = $stages->only(array_keys($remaining))->sortBy(fn ($role) => $role === 'التخطيط' ? 0 : 1);
    }

    /** Count each piece exactly once, even if the same product is at several stages. */
    public function summary(object $line, Collection $items, ?array $coverage, bool $dispatched): array
    {
        if ($dispatched) {
            return [self::describe(['kind' => 'dispatched', 'quantity' => $line->quantity])];
        }

        $rows = [];
        foreach ($items as $unit) {
            $kind = match (true) {
                (bool) $unit->picked_at => 'picked',
                ! $unit->stage_id => 'ready',
                (bool) $unit->help_id => 'help',
                (bool) $unit->report_id => 'review',
                (bool) $unit->stock_pick => $unit->worker_id ? 'packing' : 'awaiting_bag',
                (bool) $unit->self_service => $unit->worker_id ? 'started' : 'queued',
                ! $unit->worker_id => 'unassigned',
                default => 'assigned',
            };
            $embroidered = $this->embroideredLines[$line->id] ?? $this->embroideredBatches[$unit->batch_id];
            $stock = ! $embroidered && $unit->location_id !== null;
            $key = $kind.'-'.$unit->stage_id.'-'.(int) $embroidered.'-'.(int) $stock;
            $rows[$key] ??= compact('kind', 'embroidered', 'stock') + ['stage' => $unit->name_ar, 'quantity' => 0];
            $rows[$key]['quantity']++;
        }

        if ($coverage) {
            $embroidered = $this->embroideredLines[$line->id] ?? false;
            if ($coverage['available']) {
                $rows[] = ['kind' => 'available', 'embroidered' => $embroidered, 'quantity' => $coverage['available']];
            }
            foreach ($coverage['production'] as $stage => $quantity) {
                $rows[] = ['kind' => 'production', 'embroidered' => $embroidered, 'stage' => $stage, 'quantity' => $quantity];
            }
            if ($coverage['missing']) {
                $rows[] = ['kind' => 'missing', 'embroidered' => $embroidered, 'quantity' => $coverage['missing']];
            }
        }

        return array_map(self::describe(...), array_values($rows));
    }

    private static function describe(array $row): array
    {
        $stage = preg_replace('/\s*\(تجريبي\)$/u', '', $row['stage'] ?? '');
        $kind = $row['kind'];
        $status = match ($kind) {
            'review' => 'بانتظار الاعتماد',
            'help' => 'بانتظار رد المتابعة',
            'unassigned' => 'بانتظار التوزيع',
            default => '',
        };
        [$title, $detail, $tone] = match ($kind) {
            'awaiting_bag' => ['بانتظار تجهيز الكيس', 'جاهزة من المخزون', 'waiting'],
            'packing' => ['تجهيز الكيس', 'جاهزة من المخزون', 'work'],
            'queued' => ['بانتظار البدء بمرحلة '.$stage, '', 'waiting'],
            'started' => ['قيد العمل بمرحلة '.$stage, '', 'work'],
            'dispatched' => ['خرجت للتوصيل', '', 'done'],
            'picked' => ['تم تجميعها', '', 'done'],
            'ready' => [$row['embroidered'] ? 'جاهزة للتجميع' : 'متوفرة في المخزون', $row['embroidered'] ? '' : 'جاهزة للتجميع', 'done'],
            'available' => ['متوفرة في المخزون', 'بانتظار الحجز', 'done'],
            'production' => ['قيد الإنتاج', $stage.' · لا يلزم أمر جديد لهذه الكمية', 'work'],
            'missing' => ['غير متوفرة في المخزون', $row['quantity'].' قطعة تحتاج إلى إنتاج', 'missing'],
            default => [
                $row['stock'] ? 'متوفرة في المخزون' : $stage,
                implode(' · ', array_filter([$row['stock'] ? 'محجوزة للطلب · '.$stage : '', $status])),
                $row['stock'] ? 'done' : ($status ? 'waiting' : 'work'),
            ],
        };

        return $row + compact('title', 'detail', 'tone');
    }
}
