<?php

namespace App\Models;

use App\Models\Concerns\HasDisplayOrder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BookDecoration extends Model
{
    use HasDisplayOrder, HasFactory;

    protected $fillable = [
        'image',
        'name',
    ];

    protected $casts = [
        'order_display' => 'integer',
    ];
}
