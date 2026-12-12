<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class OrderSearch
{
    public static function apply(Builder $query, string $search, bool $includeDiscountCode = false): void
    {
        $ascii = CustomerPhone::asciiDigits($search);
        if (preg_match('/^#\s*([0-9]+)$/D', $ascii, $match)) {
            $query->whereKey($match[1]);

            return;
        }

        $namePattern = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        $phone = preg_replace('/[\s().-]/u', '', $ascii) ?? '';
        $phones = [];
        if (preg_match('/^\+?[0-9]+$/D', $phone)) {
            $phones = [$phone, $search];
            try {
                $normalized = CustomerPhone::normalize($phone);
                $phones[] = $normalized;
                if (str_starts_with($normalized, '07')) {
                    $phones[] = '962'.substr($normalized, 1);
                }
            } catch (ValidationException) {
                // Partial phone numbers can still match the stored value.
            }
        }
        $phones = array_unique($phones);

        $query->where(function (Builder $orders) use ($ascii, $namePattern, $phones, $includeDiscountCode) {
            if (ctype_digit($ascii)) {
                $orders->whereKey($ascii);
            }
            $orders->orWhereRaw("username_ar LIKE ? ESCAPE '!'", [$namePattern])
                ->orWhereRaw("username_en LIKE ? ESCAPE '!'", [$namePattern])
                ->orWhereHas('customer', function (Builder $customer) use ($namePattern, $phones) {
                    $customer->whereRaw("name LIKE ? ESCAPE '!'", [$namePattern]);
                    foreach ($phones as $phone) {
                        $customer->orWhere('phone', 'like', '%'.$phone.'%');
                    }
                });

            if ($includeDiscountCode) {
                $orders->orWhereHas('discountCode', fn (Builder $codes) => $codes
                    ->whereRaw("LOWER(discount_code) LIKE ? ESCAPE '!'", [mb_strtolower($namePattern)])
                    ->orWhereRaw("code_name LIKE ? ESCAPE '!'", [$namePattern]));
            }

            foreach ($phones as $phone) {
                $pattern = '%'.$phone.'%';
                $orders->orWhere('user_phone_number', 'like', $pattern)
                    ->orWhere('delivery_number_one', 'like', $pattern)
                    ->orWhere('delivery_number_two', 'like', $pattern);
            }
        });
    }
}
