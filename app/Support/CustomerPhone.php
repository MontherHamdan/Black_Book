<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

class CustomerPhone
{
    public static function asciiDigits(string $value): string
    {
        return strtr($value, array_combine(
            preg_split('//u', '٠١٢٣٤٥٦٧٨٩۰۱۲۳۴۵۶۷۸۹', -1, PREG_SPLIT_NO_EMPTY),
            str_split('01234567890123456789')
        ));
    }

    public static function normalize(string $value, string $field = 'phone'): string
    {
        $phone = preg_replace('/[\s().-]/u', '', self::asciiDigits($value)) ?? '';
        if (str_starts_with($phone, '00')) {
            $phone = '+'.substr($phone, 2);
        }
        if (str_starts_with($phone, '+962')) {
            $phone = '0'.substr($phone, 4);
        } elseif (str_starts_with($phone, '962')) {
            $phone = '0'.substr($phone, 3);
        }

        if (! preg_match('/^(?:07[789][0-9]{7}|\+[1-9][0-9]{6,14})$/D', $phone)) {
            throw ValidationException::withMessages([$field => 'أدخل رقم هاتف صحيح مع مفتاح الدولة إذا كان الرقم دولياً.']);
        }

        return $phone;
    }
}
