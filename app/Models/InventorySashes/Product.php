<?php

namespace App\Models\InventorySashes;

use App\Models\Concerns\HasDisplayOrder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Product extends Model
{
    use HasDisplayOrder {
        saveDisplayOrder as private writePositions;
    }

    public const TYPES = ['accessory', 'graduation_wear'];

    public const WEAR_KINDS = ['sash', 'american_sash', 'cap', 'robe', 'other'];

    protected $attributes = ['is_active' => true];

    protected $fillable = ['name', 'description', 'price', 'category_id', 'product_type', 'is_active', 'wear_kind', 'extra_placement_price'];

    protected $casts = ['price' => 'decimal:2', 'extra_placement_price' => 'decimal:2', 'order_display' => 'integer', 'is_active' => 'boolean'];

    // Called inside the product transaction, before taking individual product locks.
    public static function lockDisplayOrder(): Collection
    {
        // The permanent category row also serializes the first insert in an empty catalog.
        ProductCategory::lockForUpdate()->findOrFail(ProductCategory::DEFAULT_ID, ['id']);

        return static::inDisplayOrder()->lockForUpdate()->get(['id', 'order_display'])->keyBy('id');
    }

    public function moveToPosition(Collection $items, int $position): void
    {
        $order = $items->except([$this->id])->modelKeys();
        array_splice($order, $position - 1, 0, [$this->id]);
        $items->put($this->id, $this);
        self::saveDisplayOrder($items, $order);
    }

    public static function closeDisplayGap(Collection $items): void
    {
        self::saveDisplayOrder($items, $items->keys()->all());
    }

    private static function saveDisplayOrder(Collection $items, array $order): void
    {
        $changed = [];
        foreach ($order as $index => $id) {
            if ($items[$id]->order_display !== $index + 1) {
                $changed[] = $id;
            }
        }
        if ($changed) {
            // Release only moving positions before assigning their unique new values.
            static::whereKey($changed)->toBase()->update(['order_display' => null]);
            self::writePositions($items, $order);
        }
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'category_id');
    }

    public function typeLabel(): string
    {
        return $this->product_type === null
            ? __('inventory_sashes.not_set')
            : __('inventory_sashes.type_'.$this->product_type);
    }

    public function colors(): HasMany
    {
        return $this->hasMany(ProductColor::class)->orderBy('id');
    }

    public function optionGroups(): HasMany
    {
        return $this->hasMany(ProductOptionGroup::class)->orderBy('position')->orderBy('id');
    }

    public function optionValues(): HasManyThrough
    {
        return $this->hasManyThrough(ProductOptionValue::class, ProductOptionGroup::class);
    }

    public function productionStages(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(ProductionStage::class, 'product_stages', 'product_id', 'stage_id')
            ->orderByPivot('position');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(ProductQuestion::class)->orderBy('position')->orderBy('id');
    }

    public function detailedQuestions(): HasMany
    {
        return $this->hasMany(ProductDetailedQuestion::class)->orderBy('position')->orderBy('id');
    }
}
