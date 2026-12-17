<?php

namespace App\Models\InventorySashes;

use Illuminate\Database\Eloquent\Model;

class ProductOptionValue extends Model
{
    public $timestamps = false;

    protected $fillable = ['name', 'note', 'hex', 'price_delta', 'is_default', 'position'];

    protected $casts = ['is_default' => 'boolean', 'price_delta' => 'decimal:2'];
}
