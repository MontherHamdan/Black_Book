<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\InventorySashes\Product;
use App\Models\Setting;
use App\Services\InventorySashes\WorkshopBlanks;
use App\Services\InventorySashes\WorkshopLineDetails;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class SashGraduationWearController extends Controller
{
    public function storefront(): JsonResponse
    {
        return response()->json(['visible' => Setting::sashStorefrontVisible()])
            ->header('Cache-Control', 'no-store');
    }

    public function index(Request $request): JsonResponse
    {
        $query = $this->products()->inDisplayOrder();
        $customize = $request->boolean('customization');
        if ($customize) {
            $query->select('products.*')->selectSub(
                \Illuminate\Support\Facades\DB::table('product_stages')->selectRaw('count(*)')
                    ->whereColumn('product_id', 'products.id'), 'stage_count'
            )->with(['colors', 'questions', 'detailedQuestions', 'optionGroups.values', 'productionStages']);
        }

        return response()->json([
            'data' => $query->get()->map(fn (Product $product) => [
                'id' => $product->id,
                'name' => $product->name,
                'description' => $product->description,
                'price' => $product->price,
                'image_url' => $product->main_image_path
                    ? route('api.sashes.graduation-wear.image', $product, absolute: false)
                    : null,
            ] + ($customize ? $this->customization($product) : [])),
        ])->header('Cache-Control', 'no-cache');
    }

    private function customization(Product $product): array
    {
        $hasDemoArt = $this->isDemoArt($product->main_image_path);
        $url = fn ($type, $id) => route('api.sashes.graduation-wear.preview', [$product, $type, $id], absolute: false);

        return [
            'allows_plain' => WorkshopBlanks::selectable($product),
            'ready_for_order' => $product->stage_count > 0,
            'wear_kind' => $product->wear_kind ?? 'other',
            'extra_placement_price' => $product->extra_placement_price,
            'colors' => $product->colors->map(fn ($color) => $color->only('id', 'name', 'hex') + [
                'image_url' => ($color->image_path || $hasDemoArt) ? $url('colors', $color->id) : null,
            ]),
            'option_groups' => $product->optionGroups->map(fn ($group) => $group->only('id', 'name', 'display', 'is_required') + [
                'values' => $group->values->map(fn ($value) => $value->only('id', 'name', 'note', 'hex', 'price_delta', 'is_default') + [
                    'image_url' => $value->image_path ? $url('options', $value->id) : null,
                ]),
            ]),
            'questions' => $product->questions->map(fn ($question) => $question->only('id', 'prompt')),
            'detailed_questions' => $this->detailedQuestions($product, $url),
        ];
    }

    private function detailedQuestions(Product $product, callable $url): array
    {
        $questions = $product->detailedQuestions->map(fn ($question) => $question->only(
            'id', 'prompt', 'answer_type', 'is_required', 'show_when_value_id', 'is_placement'
        ) + [
            'suggestions' => array_values(array_filter(array_map('trim', explode("\n", $question->suggestions ?? '')), 'strlen')),
            'illustration_url' => $question->illustration_path ? $url('questions', $question->id) : null,
        ]);
        if ($product->wear_kind !== 'sash') {
            return $questions->all();
        }

        // Present one field per side without changing the catalog IDs used by earlier orders.
        $placements = $questions->where('is_placement', true)->pluck('id', 'prompt');
        $fields = $questions->keyBy('id')->all();
        foreach (['يمين', 'يسار'] as $side) {
            $front = $placements->get($side.' بالطول');
            $cross = $placements->get($side.' بالعرض');
            if (! $front) {
                continue;
            }
            $fields[$front]['prompt'] = WorkshopLineDetails::side($fields[$front]['prompt'], storefront: true);
            if ($cross && ! $fields[$cross]['is_required'] && $fields[$cross]['show_when_value_id'] === $fields[$front]['show_when_value_id']) {
                $fields[$front]['suggestions'] = array_values(array_unique(array_merge(
                    $fields[$front]['suggestions'], $fields[$cross]['suggestions']
                )));
                unset($fields[$cross]);
            }
        }

        return array_values($fields);
    }

    public function image(int $product): Response
    {
        return $this->file($this->products()->findOrFail($product, ['main_image_path'])->main_image_path);
    }

    public function preview(int $product, string $type, int $id): Response
    {
        $wear = $this->products()->findOrFail($product, ['id', 'main_image_path']);
        if ($type === 'colors') {
            $color = $wear->colors()->findOrFail($id);
            $fallback = $this->isDemoArt($wear->main_image_path) ? $wear->main_image_path : null;

            return $this->file($color->image_path ?? $fallback, $color->hex);
        }

        return $this->file(match ($type) {
            'options' => $wear->optionValues()->whereKey($id)->value('image_path'),
            'questions' => $wear->detailedQuestions()->whereKey($id)->value('illustration_path'),
        });
    }

    private function isDemoArt(?string $path): bool
    {
        return $path && str_contains($path, '/demo/') && str_ends_with($path, '.svg');
    }

    private function file(?string $path, ?string $fabric = null): Response
    {
        $disk = Storage::disk('local');
        abort_unless($path && $disk->exists($path), 404);

        // Color changes apply to the bundled vector samples only. Uploaded photographs stay intact.
        if ($this->isDemoArt($path)) {
            $svg = $disk->get($path);
            $trim = request()->query('trim');
            if (is_string($trim) && preg_match('/^[0-9a-f]{6}$/iD', $trim)) {
                $svg = str_replace('#D6A33E', '#'.$trim, $svg);
            }
            if ($fabric && preg_match('/^#[0-9a-f]{6}$/iD', $fabric)) {
                $svg = preg_replace('/color="#[0-9a-f]{6}"/i', 'color="'.$fabric.'"', $svg, 1);
            }

            return response($svg, 200, [
                'Content-Type' => 'image/svg+xml', 'Cache-Control' => 'no-cache',
            ]);
        }

        return response()->file($disk->path($path), ['Cache-Control' => 'no-cache']);
    }

    private function products(): Builder
    {
        return Product::where('is_active', true)->where('product_type', 'graduation_wear');
    }
}
