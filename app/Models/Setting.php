<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    public const SASH_STOREFRONT = 'sash_storefront_visible';

    protected $fillable = ['key', 'value'];

    public static function sashStorefrontVisible(): bool
    {
        return self::where('key', self::SASH_STOREFRONT)->value('value') === '1';
    }
}
