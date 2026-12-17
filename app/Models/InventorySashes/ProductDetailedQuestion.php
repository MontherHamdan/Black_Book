<?php

namespace App\Models\InventorySashes;

use Illuminate\Database\Eloquent\Model;

class ProductDetailedQuestion extends Model
{
    public const ANSWER_TYPES = ['text', 'image', 'both', 'number'];

    public $timestamps = false;

    protected $casts = ['is_required' => 'boolean', 'is_placement' => 'boolean'];
}
