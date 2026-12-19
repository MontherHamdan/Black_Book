<?php

namespace App\Services\InventorySashes;

use App\Models\InventorySashes\Product;

class WorkshopLineDetails
{
    public static function form(object $line, Product $product): array
    {
        $config = json_decode($line->configuration ?? 'null', true);
        $spec = json_decode($line->options, true);
        $notes = $line->details ?? '';
        $values = [
            'id' => $line->id, 'product_id' => $line->product_id, 'quantity' => $line->quantity,
            'color' => $spec['color'] ?? null, 'options' => $config['options'] ?? array_diff_key($spec, ['color' => true]),
            'basic' => $config['basic'] ?? [], 'answers' => $config['answers'] ?? [],
        ];
        if ($config) {
            // Follow-up corrections can be appended to the instructions after checkout.
            if (str_starts_with($notes, $config['header'])) {
                $notes = trim(substr($notes, strlen($config['header'])));
            }
        } else {
            // Legacy orders stored the generated answers in catalog order before the free notes.
            $parts = explode("\n", $notes);
            foreach (['basic' => $product->questions, 'options' => $product->optionGroups->where('display', 'swatch'),
                'answers' => $product->detailedQuestions] as $field => $questions) {
                foreach ($questions as $question) {
                    $prefix = ($question->prompt ?? $question->name).' • ';
                    if (! str_starts_with($parts[0] ?? '', $prefix)) {
                        continue;
                    }
                    $value = substr($parts[0], strlen($prefix));
                    if ($field === 'options') {
                        $value = $question->values->firstWhere('name', $value)?->id;
                        if (! $value) {
                            continue;
                        }
                    }
                    $values[$field][$question->id] = $value;
                    array_shift($parts);
                }
            }
            $notes = implode("\n", $parts);
        }

        return $values + ['details' => $notes];
    }

    public static function uploads(object $line, Product $product): array
    {
        $uploads = [];
        if ($line->attachment) {
            $uploads['attachment'] = ['label' => 'صورة التنفيذ', 'url' => route('workshop.file', $line->id)];
        }
        foreach (json_decode($line->images ?? '[]') as $index => $image) {
            $key = $image->question_id ?? $product->detailedQuestions->firstWhere('prompt', $image->label)?->id ?? 'old-'.$index;
            $uploads[$key] = ['label' => $image->label, 'url' => route('workshop.file', [$line->id, 'image' => $index])];
        }

        return $uploads;
    }

    public static function card(object $line, Product $product): array
    {
        $values = self::form($line, $product);
        $uploads = self::uploads($line, $product);
        $color = $product->colors->find($values['color']);
        $photos = [];
        $attributes = [];
        $fields = [];
        $thread = null;
        $media = fn ($type, $id = 0) => route('workshop.order.media', [$line->id, $type, $id]);
        if ($color) {
            $attributes[] = ['label' => 'لون المنتج', 'value' => $color->name, 'hex' => $color->hex];
        }
        foreach ($product->optionGroups as $group) {
            $choice = $group->values->find($values['options'][$group->id] ?? null);
            if (! $choice) {
                continue;
            }
            if ($group->display === 'swatch') {
                $thread ??= $choice->hex;
            }
            $attributes[] = ['label' => $group->name, 'value' => $choice->name, 'hex' => $choice->hex];
            if ($choice->image_path) {
                $photos[] = ['url' => $media('option', $choice->id), 'label' => $choice->name];
            }
        }
        $main = $color?->image_path ?: $product->main_image_path;
        if ($main) {
            array_unshift($photos, ['url' => $media('product'), 'label' => $product->name.($color?->image_path ? ' · '.$color->name : '')]);
        }
        foreach ($color?->images ?? [] as $photo) {
            if ($photo->path !== $main) {
                $photos[] = ['url' => $media('color', $photo->id), 'label' => $color->name];
            }
        }
        foreach (['basic' => $product->questions, 'answers' => $product->detailedQuestions] as $field => $questions) {
            foreach ($questions as $question) {
                $value = $values[$field][$question->id] ?? null;
                $upload = $field === 'answers' ? ($uploads[$question->id] ?? null) : null;
                if (! filled($value) && ! $upload) {
                    continue;
                }
                $label = $question->prompt;
                $placement = $question->is_placement || (in_array($product->wear_kind, ['sash', 'american_sash', 'cap', 'robe'])
                    && preg_match('/يمين|يسار|شمال|بالعرض|خلف|الجنب|الأعلى|الداخل|الأمام/u', $label));
                $illustration = $question->illustration_path ? $media('question', $question->id) : null;
                $fields[] = compact('label', 'value', 'placement', 'illustration', 'upload');
                if ($upload) {
                    unset($uploads[$question->id]);
                }
            }
        }
        $notes = $values['details'];
        $config = json_decode($line->configuration ?? 'null', true);
        $base = $config['base_cents'] ?? null;
        if (! $config && $line->unit_cents !== null && $product->price !== null) {
            try {
                $pricing = app(WorkshopPricing::class);
                if ($pricing->unit($product, $values, false) === $line->unit_cents) {
                    $base = $pricing->cents($product->price);
                }
            } catch (\Illuminate\Validation\ValidationException) {
                // The current catalog cannot reconstruct the historical price breakdown.
            }
        }

        return compact('product', 'color', 'thread', 'photos', 'attributes', 'fields', 'uploads', 'notes', 'base');
    }
}
