<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    public const ROLE_ADMIN = 'admin';
    public const ROLE_WORKSHOP = 'workshop';
    public const ROLE_DESIGNER = 'designer';
    public const ROLE_SUPERVISOR = 'supervisor';
    public const ROLE_PRINTER = 'printer';
    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'title',
        'image',
        'password',
        'is_admin',
        'role',
        'base_order_price',
        'decoration_price',
        'custom_gift_price',
        'internal_image_price',
        'penalized_until',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'is_admin' => 'boolean',
        'penalized_until' => 'datetime',
    ];

    /*
     |--------------------------------------------------------------------------
     | Role Helpers
     |--------------------------------------------------------------------------
     */

    public function isAdmin(): bool
    {
        // دعم للحالتين: role أو is_admin القديم
        return $this->role === self::ROLE_ADMIN || $this->is_admin;
    }

    public function isDesigner(): bool
    {
        return $this->role === self::ROLE_DESIGNER;
    }
    public function isSupervisor(): bool
    {
        return $this->role === self::ROLE_SUPERVISOR;
    }

    public function canManageOrders(): bool
    {
        return $this->isAdmin() || $this->isSupervisor();
    }

    public function canEditOrderDetails(): bool
    {
        return $this->canManageOrders() || $this->isDesigner();
    }

    /**
     * Whether the user can move orders to the trash.
     */
    public function canDeleteOrders(): bool
    {
        return $this->canManageOrders();
    }

    public function isPrinter(): bool
    {
        return $this->role === self::ROLE_PRINTER;
    }

    public function isPenalized(): bool
    {
        if ($this->penalized_until && $this->penalized_until->isFuture()) return true;
        
        $threshold = \App\Models\Setting::where('key', 'max_modification_orders')->value('value') ?? 5;
        $modCount = \App\Models\Order::where('designer_id', $this->id)->where('status', 'needs_modification')->count();
        
        return $modCount >= (int) $threshold;
    }

    /*
     |--------------------------------------------------------------------------
     | Relations
     |--------------------------------------------------------------------------
     */

    public function designerOrders()
    {
        return $this->hasMany(Order::class, 'designer_id');
    }

    public function canAccessAdmin()
    {
        return $this->is_admin == 1 || in_array($this->role, [self::ROLE_DESIGNER, self::ROLE_ADMIN, self::ROLE_SUPERVISOR, self::ROLE_PRINTER]);
    }
}
