<?php

namespace App\Services\InventorySashes;

use App\Models\InventorySashes\Product;

class WorkshopLineDetails
{
    /** Keep catalog IDs and historical storefront artwork intact. */
    public static function side(string $prompt, bool $storefront = false): string
    {
        return match ($prompt) {
            'يمين بالطول', 'من اليمين' => $storefront ? 'من اليمين' : 'يمين',
            'يسار بالطول', 'من الشمال', 'من اليسار' => $storefront ? 'من اليسار' : 'شمال',
            default => $prompt,
        };
    }

    public static function form(object $line, Product $product): array
    {
        $config = json_decode($line->configuration ?? 'null', true);
        $spec = json_decode($line->options, true);
        $notes = $line->details ?? '';
        $sash = $product->wear_kind === 'sash';
        $legacyNames = $sash ? ['لون الأطراف والكتابة' => 'لون التطريز والشراشيب',
            'يمين بالطول' => 'من اليمين', 'يسار بالطول' => 'من الشمال', 'يمين بالعرض' => 'بالعرض'] : [];
        $values = [
            'id' => $line->id, 'product_id' => $line->product_id, 'quantity' => $line->quantity,
            'plain' => (int) ($config['plain'] ?? false),
            'color' => $spec['color'] ?? null, 'options' => $config['options'] ?? array_diff_key($spec, ['color' => true]),
            'basic' => $config['basic'] ?? [], 'answers' => $config['answers'] ?? [],
        ];
        if ($config) {
            // Follow-up corrections can be appended to the instructions after checkout.
            // Keep the original instructions visible if questions or options have since been removed.
            $catalogComplete = ! array_diff(array_keys($values['basic']), $product->questions->modelKeys())
                && ! array_diff(array_keys($values['answers']), $product->detailedQuestions->modelKeys())
                && ! array_diff($values['options'], $product->optionGroups->flatMap(fn ($group) => $group->values->modelKeys())->all());
            if ($catalogComplete && str_starts_with($notes, $config['header'])) {
                $notes = trim(substr($notes, strlen($config['header'])));
            }
        } else {
            // Legacy orders stored the generated answers in catalog order before the free notes.
            $parts = explode("\n", $notes);
            foreach (['basic' => $product->questions, 'options' => $product->optionGroups->where('display', 'swatch'),
                'answers' => $product->detailedQuestions] as $field => $questions) {
                foreach ($questions as $question) {
                    $prompt = $question->prompt ?? $question->name;
                    $prefix = $prompt.' • ';
                    if (isset($legacyNames[$prompt]) && str_starts_with($parts[0] ?? '', $legacyNames[$prompt].' • ')) {
                        $prefix = $legacyNames[$prompt].' • ';
                    }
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

        if ($sash) {
            // Old orders had one undirected horizontal text and allowed a back on regular sashes.
            // Never silently give those instructions a new position.
            $header = $config['header'] ?? ($line->details ?? '');
            $legacy = [];
            foreach ($product->detailedQuestions as $question) {
                $text = $values['answers'][$question->id] ?? null;
                if (! filled($text)) {
                    continue;
                }
                if ($question->prompt === 'يمين بالعرض' && preg_match('/^بالعرض • /mu', $header)) {
                    $legacy[] = 'بالعرض (الجهة غير محددة) • '.$text;
                } elseif ($question->prompt === 'من الخلف' && $question->show_when_value_id
                    && ! in_array($question->show_when_value_id, $values['options'])) {
                    $legacy[] = 'نص خلفي سابق (للمراجعة) • '.$text;
                } else {
                    continue;
                }
                unset($values['answers'][$question->id]);
            }
            $notes = trim(implode("\n", $legacy)."\n".$notes);
        }

        return $values + ['details' => $notes];
    }

    /** Older uploads stored the prompt instead of the question ID. Retain unlinked files as references. */
    public static function imageKeys(object $line, Product $product): array
    {
        $questions = $product->detailedQuestions->whereIn('answer_type', ['image', 'both']);
        $keys = [];
        foreach (json_decode($line->images ?? '[]') as $index => $image) {
            $question = isset($image->question_id) ? $questions->find($image->question_id)
                : $questions->firstWhere('prompt', $image->label);
            $keys[$index] = $question && ! in_array($question->id, $keys, true) ? $question->id : 'old-'.$index;
        }

        return $keys;
    }

    public static function uploads(object $line, Product $product): array
    {
        $uploads = [];
        if ($line->attachment) {
            $uploads['attachment'] = ['label' => 'صورة التنفيذ', 'url' => route('workshop.file', $line->id)];
        }
        $keys = self::imageKeys($line, $product);
        foreach (json_decode($line->images ?? '[]') as $index => $image) {
            $uploads[$keys[$index]] = ['label' => $image->label, 'url' => route('workshop.file', [$line->id, 'image' => $index])];
        }

        return $uploads;
    }

    public static function card(object $line, Product $product, iterable $gallery, bool $forTask = false): array
    {
        $values = self::form($line, $product);
        $config = json_decode($line->configuration ?? 'null', true);
        $uploads = self::uploads($line, $product);
        $color = $product->colors->find($values['color']);
        $photos = [];
        $attributes = [];
        $labelParts = [$product->name];
        $fields = [];
        $thread = null;
        $media = fn ($type, $id = 0) => route($forTask ? 'workshop.task.media' : 'workshop.order.media', [$line->id, $type, $id]);
        if ($color) {
            $labelParts[] = $color->name;
            $attributes[] = ['label' => 'لون المنتج', 'value' => $color->name, 'hex' => $color->hex];
        }
        foreach ($product->optionGroups as $group) {
            $choice = $group->values->find($values['options'][$group->id] ?? null);
            if (! $choice) {
                continue;
            }
            if ($group->display === 'swatch') {
                $thread ??= $choice->hex;
            } else {
                $labelParts[] = $group->name.' '.$choice->name;
            }
            $attributes[] = ['label' => $group->name, 'value' => $choice->name, 'hex' => $choice->hex];
            if (! $forTask && $choice->image_path) {
                $photos[] = ['url' => $media('option', $choice->id), 'label' => $choice->name];
            }
        }
        $originalLabel = $line->label === implode(' · ', $labelParts) ? null : $line->label;
        $main = $color?->image_path ?: $product->main_image_path;
        if ($main) {
            array_unshift($photos, ['url' => $media('product'), 'label' => $product->name.($color?->image_path ? ' · '.$color->name : '')]);
        }
        foreach ($forTask ? [] : ($color?->images ?? []) as $photo) {
            if ($photo->path !== $main) {
                $photos[] = ['url' => $media('color', $photo->id), 'label' => $color->name];
            }
        }
        foreach ($gallery as $photo) {
            $photos[] = ['url' => $media('gallery', $photo->id), 'label' => 'من معرض '.$product->name];
        }
        foreach (['basic' => $product->questions, 'answers' => $product->detailedQuestions] as $field => $questions) {
            foreach ($questions as $question) {
                $value = $values[$field][$question->id] ?? null;
                $upload = $field === 'answers' ? ($uploads[$question->id] ?? null) : null;
                if (! filled($value) && ! $upload) {
                    continue;
                }
                $label = $product->wear_kind === 'sash' && ! empty($config['simple_sides'])
                    ? self::side($question->prompt) : $question->prompt;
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
        $card = compact('product', 'color', 'thread', 'photos', 'attributes', 'fields', 'uploads', 'notes', 'originalLabel');
        if ($forTask) {
            return $card;
        }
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

        return $card + compact('base');
    }
}
