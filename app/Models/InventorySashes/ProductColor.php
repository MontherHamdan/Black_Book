<?php

namespace App\Models\InventorySashes;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductColor extends Model
{
    public $timestamps = false;

    protected $fillable = ['name', 'hex'];

    public function images(): HasMany
    {
        return $this->hasMany(ProductColorImage::class)->orderBy('id');
    }
}
