<?php

namespace App\Services\InventorySashes;

use App\Models\InventorySashes\Product;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** A profile describes physical work already done beyond the ordinary cut stock. */
final class WorkshopBlanks
{
    public static function sewing(object $stage): bool
    {
        return in_array(strtoupper($stage->code), ['DEMO-SEW', 'SEW', 'SEWING'], true)
            || preg_match('/^(?:مرحلة\s+)?(?:ال)?خياط[ةه]\b/u', trim($stage->name_ar)) === 1;
    }

    public static function embroideryOption(object $group): bool
    {
        return preg_match('/^(?:ال)?تطريز$/u', trim($group->name)) === 1;
    }

    public static function selectable(Product $product): bool
    {
        return ! $product->optionGroups->contains(self::embroideryOption(...))
            && $product->productionStages->contains(fn ($stage) => WorkshopOrderStages::role($stage) !== null);
    }

    public static function plain(Product $product, array $input): bool
    {
        foreach ($product->optionGroups as $group) {
            if (self::embroideryOption($group)) {
                $choice = $group->values->find((int) ($input['options'][$group->id] ?? 0));

                return $choice && preg_match('/^(?:ساد[ةه]|بدون تطريز)$/u', trim($choice->name));
            }
        }

        return ! empty($input['plain']) && self::selectable($product);
    }

    public static function measurements(Product $product): Collection
    {
        return $product->wear_kind === 'robe'
            ? $product->detailedQuestions->filter(fn ($q) => preg_match('/طول|وزن|مقاس/u', $q->prompt))
            : collect();
    }

    public static function physicalOptions(Product $product, array $options, array $answers): array
    {
        // The completed stages must also match the start of the order's route.
        foreach ($product->optionGroups as $group) {
            if (self::embroideryOption($group)) {
                unset($options[$group->id]);
            }
        }
        foreach (self::measurements($product) as $field) {
            $value = trim($answers[$field->id] ?? '');
            $options['measure-'.$field->id] = is_numeric($value) ? (string) (float) $value : $value;
        }
        $options = array_map(fn ($value) => is_numeric($value) ? (string) $value : $value, array_filter($options, 'filled'));
        ksort($options);

        return $options;
    }

    private static function profile(int $product, array $completed, array $options, string $label): object
    {
        ksort($options);
        $variant = hash('sha256', json_encode([$product, $completed, $options], JSON_THROW_ON_ERROR));
        $profiles = DB::table('workshop_blank_profiles')->where('variant', $variant);
        if (! $profiles->exists()) {
            DB::table('workshop_blank_profiles')->insert([
                'product_id' => $product, 'variant' => $variant, 'label' => $label,
                'options' => json_encode($options, JSON_THROW_ON_ERROR),
                'completed' => json_encode($completed, JSON_THROW_ON_ERROR), 'depth' => count($completed),
            ]);
        }

        return $profiles->first();
    }

    /** Only stages before personalisation can produce interchangeable stock. */
    public static function checkpoints(): Collection
    {
        return DB::table('product_stages as ps')->join('production_stages as s', 's.id', 'ps.stage_id')
            ->leftJoin('workshop_conditions as c', fn ($join) => $join->on('ps.product_id', 'c.product_id')->on('ps.stage_id', 'c.stage_id'))
            ->orderBy('ps.position')->get(['ps.product_id', 'ps.stock_after', 'ps.position', 's.id', 's.name_ar', 's.code', 's.is_active', 'c.option_id'])
            ->groupBy('product_id')->map(function ($steps) {
                $allowed = collect();
                $exclude = [];
                foreach ($steps as $stage) {
                    if (! $stage->is_active || WorkshopOrderStages::role($stage)) {
                        if (! $stage->option_id) {
                            break;
                        }
                        // E.g. a plain cap skips planning and embroidery, unlike an embroidered cap.
                        $exclude[] = $stage->option_id;
                    } elseif ($stage->stock_after ?? true) {
                        $stage->exclude = array_unique($exclude);
                        $allowed->push($stage);
                    }
                }

                return $allowed;
            });
    }

    /** Use the actual option-filtered route, retaining every intermediate step. */
    private static function target(array $recipe, ?int $requested): array
    {
        $stages = DB::table('production_stages')->whereIn('id', array_column($recipe, 'stage_id'))->get()->keyBy('id');
        foreach ($recipe as $index => $step) {
            $stage = $stages->get($step['stage_id']);
            if (! $stage?->is_active || WorkshopOrderStages::role($stage)) {
                break;
            }
            if (($step['stock_after'] ?? true) && ($requested === null || $requested === $stage->id)) {
                return [$index, $stage->name_ar];
            }
        }

        throw \Illuminate\Validation\ValidationException::withMessages([
            'workshop' => 'اختر مرحلة تخزين مفعّلة لهذا المنتج ومواصفاته قبل التخطيط أو التطريز.',
        ]);
    }

    public static function opening(Product $product, array $spec, array $route, array $input): ?object
    {
        if (! isset($route['origin'])) {
            WorkshopStock::check(empty($input['completed_stage']), 'حدّد مراحل المنتج أولًا.');
            return null;
        }
        $recipe = json_decode($route['recipe'], true, flags: JSON_THROW_ON_ERROR);
        $ids = array_column($recipe, 'stage_id');
        [$index, $stageName] = self::target($recipe, isset($input['completed_stage']) ? (int) $input['completed_stage'] : null);
        $completed = array_slice($ids, $route['stock_steps'], $index + 1 - $route['stock_steps']);
        if (! $completed) {
            return null;
        }

        $options = json_decode($spec['options'], true);
        $label = $spec['label'];
        $label = preg_replace('/ · (?:ال)?تطريز [^·]+/u', '', $label);
        foreach ($product->optionGroups->where('display', 'swatch') as $group) {
            $value = $group->values->find((int) ($input['options'][$group->id] ?? 0));
            WorkshopStock::check($value || ! $group->is_required, 'اختر '.$group->name);
            if ($value) {
                $options[$group->id] = $value->id;
                $label .= ' · '.$group->name.' '.$value->name;
            }
        }
        $answers = $input['answers'] ?? [];
        foreach (self::measurements($product) as $field) {
            $value = $answers[$field->id] ?? '';
            WorkshopStock::check(filled($value) && ($field->answer_type !== 'number' || (is_numeric($value) && $value > 0)),
                'أدخل '.$field->prompt.' للروب الجاهز.');
            $label .= ' · '.$field->prompt.' '.$value;
        }
        $name = preg_replace('/\s*\(تجريبي\)$/u', '', $stageName);

        return self::profile($product->id, $completed, self::physicalOptions($product, $options, $answers), $label.' · بعد '.$name);
    }

    public static function finishedPlain(Product $product, object $line, array $steps): int
    {
        $options = self::lineOptions($product, $line);
        $name = DB::table('production_stages')->where('id', end($steps)['stage_id'])->value('name_ar');
        $label = self::label($product, $line->label, $options).' · بعد '.preg_replace('/\s*\(تجريبي\)$/u', '', $name);

        return self::profile($product->id, array_column($steps, 'stage_id'), $options, $label)->id;
    }

    public static function label(Product $product, string $label, array $options): string
    {
        $label = preg_replace('/ · (?:ال)?تطريز [^·]+/u', '', $label);
        foreach ($product->optionGroups->where('display', 'swatch') as $group) {
            if ($choice = $group->values->find((int) ($options[$group->id] ?? 0))) {
                $label .= ' · '.$group->name.' '.$choice->name;
            }
        }
        foreach (self::measurements($product) as $field) {
            if (isset($options['measure-'.$field->id])) {
                $label .= ' · '.$field->prompt.' '.$options['measure-'.$field->id];
            }
        }

        return $label;
    }

    public static function lineOptions(Product $product, object $line): array
    {
        $config = json_decode($line->configuration ?? '{}', true);
        $choices = json_decode($line->options, true) + ($config['options'] ?? []);

        return self::physicalOptions($product, $choices, $config['answers'] ?? []);
    }

    /** Match in FIFO order across all variants of a product. A pending run can cover
     * demand but is never assigned to a line until its last stock step finishes. */
    public static function matchSupply(Collection $waiting, bool $reserve, ?DashboardScope $scope = null): array
    {
        if ($waiting->isEmpty() || ! config('workshop.self_service', true)) {
            return [];
        }
        $pools = DB::table('workshop_units as u')
            ->when($scope, fn ($query) => $scope->units($query))
            ->join('workshop_blank_profiles as p', 'p.id', 'u.blank_id')
            ->leftJoin('production_stages as s', 's.id', 'u.stage_id')
            ->whereIn('p.product_id', $waiting->pluck('product_id')->unique())
            ->whereNull('u.line_id')->whereNull('u.withdrawal_id')->whereNull('u.picked_at')
            ->when($reserve, fn ($q) => $q->whereNull('u.stage_id')->whereNotNull('u.location_id'),
                fn ($q) => $q->whereNotNull('u.stage_id')->whereNotNull('u.sewing_run_id'))
            ->groupBy('p.id', 'p.depth', 'u.stage_id', 's.name_ar', 'u.step')
            ->orderByDesc('p.depth')->orderByDesc('u.step')->orderBy('p.id')->orderBy('u.stage_id')
            ->selectRaw('p.id, s.name_ar, COUNT(*) AS qty')->get();
        if ($pools->isEmpty()) {
            return [];
        }
        $profiles = DB::table('workshop_blank_profiles')->whereIn('id', $pools->pluck('id'))->get()->keyBy('id');
        $products = Product::with('optionGroups', 'detailedQuestions')->whereIn('id', $profiles->pluck('product_id'))->get()->keyBy('id');
        $pools = $pools->groupBy(function ($pool) use ($profiles) {
            $profile = $profiles[$pool->id];
            $options = array_map('strval', json_decode($profile->options, true));
            ksort($options);

            return $profile->product_id.'|'.json_encode($options, JSON_THROW_ON_ERROR);
        });
        $lines = DB::table('workshop_lines')->whereIn('id', $waiting->pluck('id'))->whereNotNull('work_route')
            ->get(['id', 'product_id', 'options', 'configuration', 'work_route'])->keyBy('id');
        $packing = DB::table('production_stages')->get(['id', 'name_ar', 'code'])->filter(WorkshopOrderStages::assembly(...))->pluck('id')->all();
        $coverage = [];
        foreach ($waiting as $need) {
            $line = $lines->get($need->id);
            if (! $line || ! $products->has($line->product_id)) {
                continue;
            }
            $route = array_column(json_decode($line->work_route, true), 'stage_id');
            $physical = self::lineOptions($products[$line->product_id], $line);
            $key = $line->product_id.'|'.json_encode($physical, JSON_THROW_ON_ERROR);
            foreach ($pools->get($key, []) as $pool) {
                if (! $need->needed) {
                    break;
                }
                $profile = $profiles[$pool->id];
                $completed = json_decode($profile->completed, true);
                // A historical packed blank also covers a plain order now collected directly.
                if (count($completed) === count($route) + 1 && in_array(end($completed), $packing, true)) {
                    array_pop($completed);
                }
                if (! $pool->qty || array_slice($route, 0, $profile->depth) !== $completed) {
                    continue;
                }
                $take = min($pool->qty, $need->needed);
                if ($reserve) {
                    $ids = DB::table('workshop_units')->where('blank_id', $profile->id)->whereNull('line_id')
                        ->whereNull('stage_id')->whereNotNull('location_id')->whereNull('withdrawal_id')->whereNull('picked_at')
                        ->orderBy('id')->limit($take)->lockForUpdate()->pluck('id');
                    $take = $ids->count();
                    // The last worker collects ready stock for the same QR as pieces still to make.
                    $pick = isset($route[$profile->depth]);
                    DB::table('workshop_units')->whereIntegerInRaw('id', $ids)->update([
                        'line_id' => $line->id, 'step' => 0, 'stage_id' => $pick ? $route[$profile->depth - 1] : null,
                        'stock_pick' => $pick, 'self_service' => true,
                    ]);
                } else {
                    $coverage[$line->id][$pool->name_ar] = ($coverage[$line->id][$pool->name_ar] ?? 0) + $take;
                }
                $pool->qty -= $take;
                $need->needed -= $take;
            }
        }

        return $coverage;
    }
}
