<?php

namespace App\Models\InventorySashes;

use Illuminate\Database\Eloquent\Model;

class StockItem extends Model
{
    protected $fillable = ['name', 'is_measured', 'unit', 'quantity'];

    protected $casts = ['is_measured' => 'boolean'];

    public static function quantityPattern(bool $measured): string
    {
        return $measured ? 'regex:/^\d{1,12}(\.\d{1,4})?$/D' : 'regex:/^\d{1,12}(\.0{1,4})?$/D';
    }
}
