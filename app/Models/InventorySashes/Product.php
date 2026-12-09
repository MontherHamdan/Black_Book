<?php

namespace App\Models\InventorySashes;

use App\Models\Concerns\HasDisplayOrder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Product extends Model
{
    use HasDisplayOrder;

    protected $attributes = ['is_active' => true];

    protected $fillable = ['name', 'description', 'price', 'category_id', 'order_display', 'is_active'];

    protected $casts = ['price' => 'decimal:2', 'order_display' => 'integer', 'is_active' => 'boolean'];

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'category_id');
    }
}
