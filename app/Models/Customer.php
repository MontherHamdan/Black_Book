<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class Customer extends Authenticatable
{
    use HasApiTokens;

    protected $fillable = ['name', 'phone', 'password', 'password_changed_at'];

    protected $hidden = ['password'];

    protected $casts = ['password_changed_at' => 'datetime'];

    public function orders()
    {
        return $this->hasMany(Order::class);
    }
}
