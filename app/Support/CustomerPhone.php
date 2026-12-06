<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

class CustomerPhone
{
    public static function normalize(string $value, string $field = 'phone'): string
    {
        $value = strtr($value, array_combine(
            preg_split('//u', '٠١٢٣٤٥٦٧٨٩۰۱۲۳۴۵۶۷۸۹', -1, PREG_SPLIT_NO_EMPTY),
            str_split('01234567890123456789')
        ));
        $digits = preg_replace('/[\s()+-]/u', '', trim($value));
        if (str_starts_with($digits, '00962')) {
            $digits = '0'.substr($digits, 5);
        } elseif (str_starts_with($digits, '962')) {
            $digits = '0'.substr($digits, 3);
        }
        if (! preg_match('/^07[789][0-9]{7}$/', $digits)) {
            throw ValidationException::withMessages([$field => 'أدخل رقم هاتف أردني صحيح مثل 0791234567.']);
        }

        return $digits;
    }
}
