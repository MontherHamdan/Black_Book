<?php

namespace App\Models\InventorySashes;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Bundle extends Model
{
    protected $table = 'sash_bundles';

    protected $fillable = ['name', 'description', 'price'];

    protected $casts = ['price' => 'decimal:2'];

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'sash_bundle_products');
    }
}
