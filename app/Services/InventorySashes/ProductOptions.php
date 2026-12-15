<?php

namespace App\Services\InventorySashes;

use App\Models\InventorySashes\Product;
use App\Models\InventorySashes\ProductColor;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ProductOptions
{
    public static function saveColors(Product $product, array $rows, array &$uploaded, array &$removed): void
    {
        $existing = $product->colors()->with('images')->get()->keyBy('id');
        foreach ($rows as $index => $row) {
            $color = isset($row['id']) ? $existing->pull((int) $row['id']) : $product->colors()->make();
            if (!$color) {
                throw ValidationException::withMessages(['colors' => __('inventory_sashes.color_invalid')]);
            }
            $color->fill(['name' => $row['name'], 'hex' => $row['hex']])->save();
            self::saveColorImages($color, $row, "colors.$index", $uploaded, $removed);
        }

        foreach ($existing as $obsolete) {
            array_push($removed, ...$obsolete->images->pluck('path')->all());
            $obsolete->delete();
        }
    }

    private static function saveColorImages(ProductColor $color, array $row, string $field, array &$uploaded, array &$removed): void
    {
        $images = $color->images->keyBy('id');
        $primary = $images->firstWhere('path', $color->image_path);
        $removeIds = $row['remove_images'] ?? [];
        // Keep the existing single-image form contract for older submissions.
        if ($primary && (isset($row['image']) || !empty($row['remove_image']))) {
            $removeIds[] = $primary->id;
        }
        foreach (array_unique($removeIds) as $id) {
            $image = $images->pull($id);
            if (!$image) {
                throw ValidationException::withMessages(["$field.remove_images" => __('inventory_sashes.color_image_invalid')]);
            }
            $removed[] = $image->path;
            $image->delete();
        }

        $directory = "sash-products/$color->product_id/colors";
        $newImages = [];
        foreach ($row['images'] ?? [] as $index => $file) {
            $path = self::storeImage($file, $directory, $uploaded, 'color_image_error');
            $newImages["new:$index"] = $color->images()->create(['path' => $path]);
        }
        $replacement = null;
        if (isset($row['image'])) {
            $path = self::storeImage($row['image'], $directory, $uploaded, 'color_image_error');
            $replacement = $color->images()->create(['path' => $path]);
        }

        $selection = $row['primary_image'] ?? null;
        if ($selection !== null && $selection !== '') {
            $selected = $newImages[$selection] ?? $images->get($selection);
            if (!$selected) {
                throw ValidationException::withMessages(["$field.primary_image" => __('inventory_sashes.color_image_invalid')]);
            }
        } else {
            $selected = $replacement ?? $images->firstWhere('path', $color->image_path) ?? $images->first() ?? reset($newImages);
        }

        $color->image_path = $selected ? $selected->path : null;
        $color->save();
    }

    public static function saveDetailedQuestions(Product $product, array $rows, array &$uploaded, array &$removed): void
    {
        $existing = $product->detailedQuestions()->get()->keyBy('id');
        foreach (array_values($rows) as $index => $row) {
            $question = isset($row['id']) ? $existing->pull((int) $row['id']) : $product->detailedQuestions()->make();
            if (!$question) {
                throw ValidationException::withMessages(['detailed_questions' => __('inventory_sashes.question_unavailable')]);
            }
            $question->prompt = $row['prompt'];
            $question->answer_type = $row['answer_type'];
            $question->is_required = $row['is_required'];
            $question->position = $index + 1;
            if (isset($row['illustration']) || !empty($row['remove_illustration'])) {
                if ($question->illustration_path) {
                    $removed[] = $question->illustration_path;
                }
                $question->illustration_path = isset($row['illustration'])
                    ? self::storeImage($row['illustration'], "sash-products/$product->id/questions", $uploaded, 'question_image_error')
                    : null;
            }
            $question->save();
        }

        array_push($removed, ...$existing->pluck('illustration_path')->filter()->all());
        $product->detailedQuestions()->whereKey($existing->keys()->all())->delete();
    }

    private static function storeImage(UploadedFile $file, string $directory, array &$uploaded, string $error): string
    {
        $path = $file->store($directory, 'local');
        if (!$path) {
            throw new RuntimeException(__('inventory_sashes.'.$error));
        }
        $uploaded[] = $path;

        return $path;
    }
}
