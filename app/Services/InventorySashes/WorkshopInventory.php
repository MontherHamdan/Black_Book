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

    public function inventory(): Collection
    {
        return $this->stock->balances()->map(fn ($row) => [
            'variant' => $row['variant'], 'label' => $row['label'], 'batch' => $row['batch'],
            'available' => $row['available'], 'reserved' => $row['demand'], 'missing' => $row['shortage'],
            'toProduce' => $row['missing'], 'line' => $row['line']->id ?? null, 'locations' => $row['locations'],
        ])->sortBy('label')->sortByDesc('missing')->values();
    }

    public function sewn(): Collection
    {
        return DB::table('workshop_units as u')->join('workshop_sewing_runs as r', 'u.sewing_run_id', 'r.id')
            ->leftJoin('workshop_locations as p', 'p.id', 'u.location_id')
            ->whereNull('u.withdrawal_id')->groupBy('r.id', 'r.label', 'u.stage_id', 'p.stand', 'p.shelf')
            ->selectRaw('r.id, r.label, u.stage_id, p.stand, p.shelf, COUNT(*) AS quantity')->orderByDesc('r.id')->get();
    }

    /** Reserve only surplus blanks, keeping the trim and finished stock out of normal order allocation. */
    public function sew(array $input, int $actor): int
    {
        return DB::transaction(function () use ($input, $actor) {
            $product = Product::where('wear_kind', 'sash')->lockForUpdate()->findOrFail($input['product_id']);
            $existing = DB::table('workshop_sewing_runs')->where('submission', $input['submission'])->lockForUpdate()->first();
            if ($existing) {
                abort_unless($existing->created_by === $actor, 403);

                return $existing->id;
            }
            $spec = $this->stock->specification($product, $input);
            $route = $this->stock->recipe($product, $spec);
            $step = json_decode($route['recipe'], true)[$route['stock_steps']] ?? null;
            $stage = $step ? DB::table('production_stages')->find($step['stage_id']) : null;
            WorkshopStock::check($route['stock_steps'] === 1 && $stage
                && (in_array(strtoupper($stage->code), ['DEMO-SEW', 'SEW', 'SEWING'], true)
                    || preg_match('/^(?:مرحلة\s+)?(?:ال)?خياط[ةه]\b/u', trim($stage->name_ar))),
                'يجب أن يتضمن مسار الوشاح القص ثم الخياطة.');
            $choices = json_decode($spec['options'], true);
            foreach ($product->optionGroups->where('display', 'swatch') as $group) {
                $value = $group->values->find((int) ($input['options'][$group->id] ?? 0));
                WorkshopStock::check((bool) $value, 'اختر '.$group->name);
                $choices[$group->id] = $value->id;
                $spec['label'] .= ' · '.$group->name.' '.$value->name;
            }
            $spec['options'] = json_encode($choices, JSON_THROW_ON_ERROR);
            $this->stock->allocate($spec['variant']);
            $ids = $this->stock->available($spec['variant'])->orderBy('u.id')->limit($input['quantity'])->lockForUpdate()->pluck('u.id');
            WorkshopStock::check($ids->count() === (int) $input['quantity'],
                'المتاح بعد حجز طلبات الزبائن '.$ids->count().' قطعة. أكمل القص أولاً أو خفّض الكمية.');
            $run = DB::table('workshop_sewing_runs')->insertGetId($spec + [
                'submission' => $input['submission'], 'quantity' => $ids->count(), 'sewing_step' => json_encode($step, JSON_THROW_ON_ERROR),
                'created_by' => $actor, 'created_at' => now(),
            ]);
            DB::table('workshop_units')->whereIntegerInRaw('id', $ids)->update([
                'self_service' => true, 'stage_id' => $stage->id, 'sewing_run_id' => $run, 'step' => 0,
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
            $variant = $spec['variant'];
            $free = $this->stock->available($variant)->where('u.location_id', $place->id);
            $before = (clone $free)->count();
            $counting = $input['kind'] === 'count';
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
                $batch = $this->stock->batch($spec, $this->stock->recipe($product, $spec, allowUnconfigured: true), $delta, $actor,
                    (string) Str::uuid(), readyLocation: $place->id);
                $this->stock->allocate($variant);
                $allocated = DB::table('workshop_units')->where('batch_id', $batch)->whereNotNull('line_id')->count();
            }

            $entry = [
                'submission' => $input['submission'], 'created_by' => $actor, 'created_at' => now(),
                'kind' => $input['kind'], 'note' => $input['note'] ?? null, 'variant' => $variant,
                'label' => $spec['label'], 'location_id' => $place->id, 'before_qty' => $before,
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
