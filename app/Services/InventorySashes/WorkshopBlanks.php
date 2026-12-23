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

    public static function measurements(Product $product): Collection
    {
        return $product->wear_kind === 'robe'
            ? $product->detailedQuestions->filter(fn ($q) => preg_match('/طول|وزن|مقاس/u', $q->prompt))
            : collect();
    }

    public static function physicalOptions(Product $product, array $options, array $answers): array
    {
        // Embroidery on a cap changes its future route, not the sewn blank.
        if ($product->wear_kind === 'cap') {
            foreach ($product->optionGroups as $group) {
                if (preg_match('/^(?:ال)?تطريز$/u', trim($group->name))) {
                    unset($options[$group->id]);
                }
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
    public static function stages(Collection $steps): Collection
    {
        return $steps->takeUntil(fn ($stage) => WorkshopOrderStages::role($stage) !== null);
    }

    public static function opening(Product $product, array $spec, array $route, array $input): ?object
    {
        if (empty($input['completed_stage']) && ($route['origin'] ?? null) !== 'direct') {
            return null;
        }
        $ids = array_column(json_decode($route['recipe'], true), 'stage_id');
        $stages = DB::table('production_stages')->whereIn('id', $ids)->get()->keyBy('id');
        $steps = self::stages(collect($ids)->map(fn ($id) => $stages[$id]));
        if (empty($input['completed_stage']) && (! $steps->first() || ! self::sewing($steps->first()))) {
            return null;
        }
        $index = $steps->search(fn ($stage) => $stage->id === (int) ($input['completed_stage'] ?? $ids[0]));
        WorkshopStock::check(isset($route['origin']) && $index !== false, 'اختر آخر مرحلة مكتملة من مسار القطعة السادة.');
        $completed = array_slice($ids, $route['stock_steps'], $index + 1 - $route['stock_steps']);
        if (! $completed) {
            return null;
        }

        $options = json_decode($spec['options'], true);
        $label = $spec['label'];
        if ($product->wear_kind === 'cap') {
            $label = preg_replace('/ · (?:ال)?تطريز [^·]+/u', '', $label);
        }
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
        $name = preg_replace('/\s*\(تجريبي\)$/u', '', $steps[$index]->name_ar);

        return self::profile($product->id, $completed, self::physicalOptions($product, $options, $answers), $label.' · بعد '.$name);
    }

    public static function reserve(Collection $waiting): void
    {
        if ($waiting->isEmpty() || ! config('workshop.self_service', true)) {
            return;
        }
        $lines = DB::table('workshop_lines')->whereIn('id', $waiting->pluck('id'))->whereNotNull('work_route')
            ->get(['id', 'product_id', 'options', 'configuration', 'work_route'])->keyBy('id');
        $profiles = DB::table('workshop_blank_profiles')->whereIn('product_id', $lines->pluck('product_id')->unique())
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('workshop_units as u')
                ->whereColumn('u.blank_id', 'workshop_blank_profiles.id')->whereNull('u.line_id')
                ->whereNull('u.stage_id')->whereNull('u.withdrawal_id')->whereNull('u.picked_at'))
            ->orderByDesc('depth')->orderBy('id')->get();
        if ($profiles->isEmpty()) {
            return;
        }
        // allocate() operates on a single product variant at a time.
        $product = Product::with('optionGroups', 'detailedQuestions')->findOrFail($lines->first()->product_id);
        $profiles = $profiles->groupBy(function ($profile) {
            $options = array_map('strval', json_decode($profile->options, true));
            ksort($options);

            return json_encode($options, JSON_THROW_ON_ERROR);
        });
        foreach ($waiting as $need) {
            $line = $lines->get($need->id);
            if (! $line) {
                continue;
            }
            $route = array_column(json_decode($line->work_route, true), 'stage_id');
            $config = json_decode($line->configuration ?? '{}', true);
            $choices = json_decode($line->options, true) + ($config['options'] ?? []);
            $physical = self::physicalOptions($product, $choices, $config['answers'] ?? []);
            foreach ($profiles->get(json_encode($physical, JSON_THROW_ON_ERROR), []) as $profile) {
                if (array_slice($route, 0, $profile->depth) !== json_decode($profile->completed, true)) {
                    continue;
                }
                $ids = DB::table('workshop_units')->where('blank_id', $profile->id)->whereNull('line_id')
                    ->whereNull('stage_id')->whereNull('withdrawal_id')->whereNull('picked_at')
                    ->orderBy('id')->limit($need->needed)->lockForUpdate()->pluck('id');
                if ($ids->isEmpty()) {
                    continue;
                }
                // The last worker collects ready stock for the same QR as the pieces still to make.
                $pick = isset($route[$profile->depth]);
                DB::table('workshop_units')->whereIntegerInRaw('id', $ids)->update([
                    'line_id' => $line->id, 'step' => 0, 'stage_id' => $pick ? $route[$profile->depth - 1] : null,
                    'stock_pick' => $pick, 'self_service' => true,
                ]);
                $need->needed -= $ids->count();
                if (! $need->needed) {
                    break;
                }
            }
        }
    }
}
