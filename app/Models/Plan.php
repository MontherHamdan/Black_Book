<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Plan extends Model
{
    use HasFactory;

    protected $fillable = [
        'title',
        'tiers',
        'discount_price',
        'book_price',
        'features',
        'person_number',
    ];

    protected $casts = [
        'features' => 'array',
        'tiers' => 'array',
        'discount_price' => 'decimal:2',
        'book_price' => 'decimal:2',
    ];
    public function discountForCount(int $count): float
    {
        if (! $this->tiers) return max(0, (float) $this->discount_price);
        foreach ($this->tiers as $tier) {
            if ($count >= $tier['min_orders'] && ($tier['max_orders'] === null || $count <= $tier['max_orders'])) {
                return (float) $tier['discount'];
            }
        }
        return 0;
    }
}