<?php

namespace App\Models\InventorySashes;

use Illuminate\Database\Eloquent\Model;

class ProductColorImage extends Model
{
    public $timestamps = false;

    protected $fillable = ['path'];
}
