<?php

namespace App\Services\InventorySashes;

use App\Models\InventorySashes\Product;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Current physical pieces, grouped before loading them. Collection and free stock
 * are views of other counts, never additional quantities in the physical total. */
final class WorkshopFlow
{
    private const COUNTS = [
        'cut' => 0, 'sew' => 0, 'stock' => 0, 'reserved' => 0, 'free' => 0,
        'plan' => 0, 'embroidery' => 0, 'shelf' => 0, 'collect' => 0, 'other' => 0,
    ];

    private static function stage(object $stage): string
    {
        return match (true) {
            WorkshopStock::isCut($stage) => 'cut',
            WorkshopBlanks::sewing($stage) => 'sew',
            WorkshopOrderStages::role($stage) === 'التخطيط' => 'plan',
            WorkshopOrderStages::role($stage) === 'التطريز' => 'embroidery',
            default => 'other',
        };
    }

    public static function rows(Collection $stages): Collection
    {
        $groups = DB::table('workshop_units as u')
            ->leftJoin('workshop_lines as l', 'l.id', 'u.line_id')
            ->leftJoin('workshop_orders as o', 'o.id', 'l.order_id')
            ->whereNull('u.withdrawal_id')->whereNull('u.picked_at')->whereNull('o.dispatched_at')
            ->groupBy('u.batch_id', 'u.blank_id', 'u.line_id', 'u.stage_id', 'u.worker_id', 'u.location_id', 'u.bag_id', 'u.stock_pick')
            ->selectRaw('u.batch_id, u.blank_id, u.line_id, u.stage_id, u.worker_id, u.location_id, u.bag_id,
                u.stock_pick, COUNT(*) AS qty')->get();
        if ($groups->isEmpty()) {
            return collect();
        }
        $batches = DB::table('workshop_batches')->whereIntegerInRaw('id', $groups->pluck('batch_id')->unique())
            ->get(['id', 'product_id', 'options', 'label', 'recipe'])->keyBy('id');
        $profiles = DB::table('workshop_blank_profiles')->whereIntegerInRaw('id', $groups->pluck('blank_id')->filter()->unique())->get()->keyBy('id');
        $lines = DB::table('workshop_lines')->whereIntegerInRaw('id', $groups->pluck('line_id')->filter()->unique())
            ->get(['id', 'order_id', 'configuration', 'work_route', 'options', 'label'])->keyBy('id');
        $products = Product::with(['optionGroups.values', 'detailedQuestions'])->whereIn('id', $batches->pluck('product_id')->unique())->get()->keyBy('id');
        $workers = DB::table('users')->whereIn('id', $groups->pluck('worker_id')->filter()->unique())->pluck('name', 'id');
        $locations = DB::table('workshop_locations')->get()->keyBy('id');
        $roles = $stages->mapWithKeys(fn ($s) => [$s->id => self::stage($s)]);
        $personal = $roles->filter(fn ($role) => in_array($role, ['plan', 'embroidery'], true))->keys()->all();
        $rows = [];
        foreach ($groups as $group) {
            $batch = $batches[$group->batch_id];
            $product = $products[$batch->product_id];
            $profile = $profiles->get($group->blank_id);
            $line = $lines->get($group->line_id);
            $options = $line ? WorkshopBlanks::lineOptions($product, $line)
                : ($profile ? json_decode($profile->options, true) : WorkshopBlanks::physicalOptions($product, json_decode($batch->options, true), []));
            ksort($options);
            $key = $product->id.'|'.json_encode($options, JSON_THROW_ON_ERROR);
            $rows[$key] ??= self::COUNTS + [
                'label' => WorkshopBlanks::label($product, $line->label ?? $batch->label, $options), 'details' => [],
            ];
            $row = &$rows[$key];
            $route = array_column(json_decode($line->work_route ?? $batch->recipe, true), 'stage_id');
            // A tailor packing a ready blank for QR handoff does no new sewing.
            $stage = $group->stock_pick ? ($route[$profile->depth] ?? null) : $group->stage_id;
            $kind = match (true) {
                (bool) $stage => $roles->get($stage, 'other'),
                ! $line => $group->location_id ? 'free' : 'sew',
                (bool) array_intersect($route, $personal) => 'shelf',
                default => 'reserved',
            };
            $row[$kind] += $group->qty;
            if (in_array($kind, ['free', 'reserved'], true)) {
                $row['stock'] += $group->qty;
            }
            if (in_array($kind, ['reserved', 'shelf'], true)) {
                $row['collect'] += $group->qty;
            }
            $place = $locations->get($group->location_id);
            $row['details'][] = [
                'kind' => $kind, 'qty' => $group->qty, 'order' => $line->order_id ?? null, 'batch' => $batch->id,
                'stage' => $stages->get($stage)?->name_ar, 'worker' => $workers->get($group->worker_id),
                'status' => $group->stock_pick ? 'بانتظار تجهيز الكيس' : ($group->bag_id ? 'بانتظار استلام الكيس' : null),
                'place' => $place ? trim($place->stand.' '.$place->shelf) : null,
            ];
            unset($row);
        }

        return collect($rows)->sortBy('label')->values();
    }
}
