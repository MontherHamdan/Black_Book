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

    /** Read actual units, including surplus that demand coverage deliberately caps. */
    public function inventory(): Collection
    {
        $needs = collect($this->stock->needs())->keyBy(fn ($row) => $row['line']->variant);
        $groups = DB::table('workshop_units as u')->join('workshop_batches as b', 'b.id', 'u.batch_id')
            ->leftJoin('production_stages as s', 's.id', 'u.stage_id')
            ->whereNull('u.withdrawal_id')->whereNull('u.picked_at')
            ->selectRaw('b.variant, MAX(b.label) AS label, MIN(b.id) AS batch_id, u.location_id, s.name_ar,
                u.line_id IS NOT NULL AS reserved, COUNT(*) AS qty')
            ->groupBy('b.variant', 'u.location_id', 's.name_ar')->groupByRaw('u.line_id IS NOT NULL')
            ->get()->groupBy('variant');

        return $groups->keys()->merge($needs->keys())->unique()->map(function ($variant) use ($groups, $needs) {
            $items = $groups->get($variant, collect());
            $need = $needs->get($variant);
            $ready = $items->where('reserved', false)->whereNull('name_ar');
            $working = $items->where('reserved', false)->whereNotNull('name_ar');

            return [
                'variant' => $variant, 'label' => $items->first()->label ?? $need['line']->label,
                'available' => $ready->sum('qty'), 'reserved' => $items->where('reserved', true)->sum('qty'),
                'working' => $working->groupBy('name_ar')->map->sum('qty'),
                'locations' => $items->groupBy('location_id'), 'batch' => $items->first()->batch_id ?? null,
                'missing' => $need['missing'] ?? 0, 'line' => $need['line']->id ?? null,
            ];
        })->sortBy('label')->sortByDesc('missing')->values();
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
