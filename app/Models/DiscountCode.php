<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DiscountCode extends Model
{
    use HasFactory;

    protected $fillable = [
        'discount_code', 'discount_value', 'discount_type', 'code_name', 'is_group', 'plan_id',
        'user_phone_number', 'delivery_number_two', 'university_id', 'governorate_id', 'city_id', 'area_id',
    ];

    protected $casts = ['is_group' => 'boolean'];

    public function effectiveDiscount(): array
    {
        return [
            'type' => $this->is_group ? 'byJd' : $this->discount_type,
            'value' => max(0, (float) ($this->is_group
                ? $this->plan?->discount_price
                : $this->discount_value)),
        ];
    }

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    public function plan()
    {
        return $this->belongsTo(Plan::class);
    }

    public function university()
    {
        return $this->belongsTo(University::class);
    }

    public function governorate()
    {
        return $this->belongsTo(Governorate::class);
    }

    public function city()
    {
        return $this->belongsTo(City::class);
    }

    public function area()
    {
        return $this->belongsTo(Area::class);
    }
}
