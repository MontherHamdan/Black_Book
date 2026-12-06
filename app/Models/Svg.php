<?php

namespace App\Models;

use App\Models\Concerns\HasDisplayOrder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Svg extends Model
{
    use HasDisplayOrder, HasFactory;

    protected $fillable = ['title', 'svg_code', 'category_id'];

    protected $casts = [
        'order_display' => 'integer',
    ];

    public function category()
    {
        return $this->belongsTo(SvgCategory::class, 'category_id');
    }
}
