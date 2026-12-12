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
        'is_active', 'starts_on', 'ends_on', 'expected_order_count',
    ];

    protected $casts = [
        'is_group' => 'boolean', 'group_locked_at' => 'datetime',
        'is_active' => 'boolean', 'starts_on' => 'date', 'ends_on' => 'date',
        'expected_order_count' => 'integer',
    ];

    public function availabilityStatus(): string
    {
        if ($this->is_active === false) return 'inactive';

        $today = now()->toDateString();
        if ($this->starts_on && $today < $this->starts_on->toDateString()) return 'scheduled';
        if ($this->ends_on && $today > $this->ends_on->toDateString()) return 'expired';

        return 'active';
    }

    public function availabilityError(): ?string
    {
        return match ($this->availabilityStatus()) {
            'inactive' => 'كود الخصم غير فعّال.',
            'scheduled' => 'كود الخصم لم يبدأ بعد.',
            'expired' => 'انتهت صلاحية كود الخصم.',
            default => null,
        };
    }

    public function effectiveDiscount(?int $count = null): array
    {
        return [
            'type' => $this->is_group ? 'byJd' : $this->discount_type,
            'value' => max(0, (float) ($this->is_group
                ? Plan::groupDiscountFor($count ?? $this->activeOrderCount(), $this->plan)
                : $this->discount_value)),
        ];
    }

    public function activeOrderCount(): int
    {
        $query = $this->orders()->notCanceled();
        return \Illuminate\Support\Facades\DB::transactionLevel() > 0
            ? $query->lockForUpdate()->get(['id'])->count()
            : $query->count();
    }

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    public function plan()
    {
        return $this->belongsTo(Plan::class);
    }

    public function deliveryTarget(): ?string
    {
        return $this->university_id ? 'university' : ($this->governorate_id ? 'home' : null);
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
