<?php

namespace App\Models\InventorySashes;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductOptionGroup extends Model
{
    public $timestamps = false;

    protected $fillable = ['name', 'display', 'is_required', 'position'];

    protected $casts = ['is_required' => 'boolean'];

    public function values(): HasMany
    {
        return $this->hasMany(ProductOptionValue::class)->orderBy('position')->orderBy('id');
    }
}
