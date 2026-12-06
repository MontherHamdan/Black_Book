<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * A group discount plan. Each plan covers one range of active orders on a group code
 * (min_orders..max_orders, null max = "and more") and gives discount_price JD off every order.
 * All ranged plans form one ladder shared by every group code; the plan picked on a code is
 * only what the customer is shown.
 */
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
        'min_orders',
        'max_orders',
    ];

    protected $casts = [
        'features' => 'array',
        // Legacy: one plan holding several ranges. Kept for rollback, no longer read.
        'tiers' => 'array',
        'discount_price' => 'decimal:2',
        'book_price' => 'decimal:2',
        'min_orders' => 'integer',
        'max_orders' => 'integer',
    ];

    public function scopeRanged(Builder $query): Builder
    {
        return $query->whereNotNull('min_orders');
    }

    /** Ranged plans, lowest range first. Inside a transaction they are share-locked against concurrent plan edits. */
    public static function ladder(): Collection
    {
        $query = static::ranged()->orderBy('min_orders')->orderBy('id');

        return (DB::transactionLevel() > 0 ? $query->sharedLock() : $query)->get();
    }

    public static function hasRanges(): bool
    {
        return static::ranged()->exists();
    }

    /**
     * JD off each order of a group code that has $count active orders. Until any plan has a range,
     * a code keeps the flat discount of its own plan (the behaviour before ranges existed).
     */
    public static function groupDiscountFor(int $count, ?self $codePlan = null): float
    {
        return max(0, (float) (static::groupPlanFor($count, $codePlan)?->discount_price ?? 0));
    }

    public static function groupPlanFor(int $count, ?self $codePlan = null, ?Collection $ladder = null): ?self
    {
        $ladder ??= static::ladder();
        if ($ladder->isEmpty()) {
            return $codePlan;
        }

        return $ladder->first(fn (self $plan) => $plan->covers($count));
    }

    /** The ladder in the shape clients already read: [{min_orders, max_orders, discount, title}]. */
    public static function ladderTiers(): array
    {
        return static::ladder()->map(fn (self $plan) => [
            'min_orders' => $plan->min_orders,
            'max_orders' => $plan->max_orders,
            'discount' => (float) $plan->discount_price,
            'title' => $plan->title,
        ])->values()->all();
    }

    /** Fewest active orders that earn any discount, or null when nothing would. */
    public static function firstDiscountThreshold(?self $codePlan = null, ?Collection $ladder = null): ?int
    {
        $ladder ??= static::ladder();
        if ($ladder->isEmpty()) {
            return (int) $codePlan?->person_number ?: null;
        }

        return $ladder->firstWhere('discount_price', '>', 0)?->min_orders;
    }

    public function covers(int $count): bool
    {
        return $this->min_orders !== null && $count >= $this->min_orders
            && ($this->max_orders === null || $count <= $this->max_orders);
    }

    public function rangeLabel(): string
    {
        if ($this->min_orders === null) return 'بدون مدى';
        if ($this->max_orders === null) return $this->min_orders.' طلب فأكثر';
        if ($this->max_orders === $this->min_orders) return $this->min_orders.' طلب';

        return $this->min_orders.'–'.$this->max_orders.' طلب';
    }
}
