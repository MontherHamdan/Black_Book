<?php

namespace App\Models\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

trait HasDisplayOrder
{
    public function scopeInDisplayOrder(Builder $query): Builder
    {
        return $query->orderByRaw('order_display IS NULL')
            ->orderBy('order_display')
            ->orderBy('id');
    }

    public function displayPosition(): array
    {
        $ids = static::inDisplayOrder()->pluck('id');
        $index = $ids->search($this->getKey(), true);
        abort_if($index === false, 404);

        return [$index + 1, $ids->count()];
    }

    public static function reorderForDisplay(array $order): void
    {
        (new static)->getConnection()->transaction(function () use ($order) {
            $items = static::inDisplayOrder()->lockForUpdate()->get(['id', 'order_display'])->keyBy('id');

            if ($items->count() !== count($order) || $items->keys()->diff($order)->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'order' => 'تغيّرت القائمة. راجعها وحاول حفظ الترتيب مرة ثانية.',
                ]);
            }

            self::saveDisplayOrder($items, array_values($order));
        }, 3);
    }

    public function updateAtDisplayPosition(?int $position, Closure $update): mixed
    {
        return $this->getConnection()->transaction(function () use ($position, $update) {
            $id = $this->getKey();
            $items = static::inDisplayOrder()
                ->when($position === null, fn (Builder $query) => $query->whereKey($id))
                ->lockForUpdate()
                ->get(['id', 'order_display'])
                ->keyBy('id');
            $item = $items->get($id);
            abort_if($item === null, 404);

            if ($position !== null) {
                $count = $items->count();
                if ($position < 1 || $position > $count) {
                    throw ValidationException::withMessages([
                        'display_position' => "اختَر رقم ترتيب من 1 إلى {$count}.",
                    ]);
                }

                $order = $items->keys()->all();
                $currentIndex = array_search($id, $order, true);
                if ($currentIndex !== $position - 1) {
                    array_splice($order, $currentIndex, 1);
                    array_splice($order, $position - 1, 0, [$id]);
                    self::saveDisplayOrder($items, $order);
                }
            }

            return $update($item->refresh());
        }, 3);
    }

    private static function saveDisplayOrder(Collection $items, array $order): void
    {
        foreach ($order as $index => $id) {
            $item = $items[$id];
            $item->order_display = $index + 1;
            if ($item->isDirty('order_display')) {
                $item->save();
            }
        }
    }
}
