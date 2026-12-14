<?php

namespace App\Models\InventorySashes;

use Illuminate\Database\Eloquent\Model;

class ProductColor extends Model
{
    public $timestamps = false;

    protected $fillable = ['name', 'hex'];
}
