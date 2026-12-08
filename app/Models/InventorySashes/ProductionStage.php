<?php

namespace App\Models\InventorySashes;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class ProductionStage extends Model
{
    protected $fillable = ['code', 'name_ar', 'description', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'stage_users', 'stage_id', 'user_id')->withTimestamps();
    }
}
