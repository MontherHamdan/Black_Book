<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class OrderSearch
{
    /** The orders table and CSV must use the same search and selected group. */
    public static function applyTableFilters(Builder $query, ?string $search, ?string $group): void
    {
        $search = trim($search ?? '');
        if ($search !== '') {
            self::apply($query, $search, includeDiscountCode: true, includeOrderDetails: true);
        }

        // The picker sends the original label, even when multiple labels match the typed text.
        if ($group !== null && $group !== '') {
            $query->whereHas('discountCode', fn (Builder $codes) => $codes
                ->where('code_name', $group)->orWhere('discount_code', $group));
        }
    }

    public static function apply(
        Builder $query,
        string $search,
        bool $includeDiscountCode = false,
        bool $includeOrderDetails = false,
    ): void {
        $ascii = CustomerPhone::asciiDigits($search);
        if (preg_match('/^#\s*([0-9]+)$/D', $ascii, $match)) {
            $query->whereKey($match[1]);

            return;
        }

        $text = new OrderSearchText($query, $search);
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

        $query->where(function (Builder $orders) use ($ascii, $text, $phones, $includeDiscountCode, $includeOrderDetails) {
            $text->whereAny($orders, 'username_ar', 'username_en');
            if (ctype_digit($ascii)) {
                $orders->orWhere('orders.id', $ascii);
            }
            $orders->orWhereHas('customer', function (Builder $customer) use ($text, $phones) {
                $text->whereAny($customer, 'name');
                foreach ($phones as $phone) {
                    $customer->orWhere('phone', 'like', '%'.$phone.'%');
                }
            });

            if ($includeDiscountCode) {
                $orders->orWhereHas('discountCode', fn (Builder $codes) => $text->whereAny($codes, 'discount_code', 'code_name'));
            }

            if ($includeOrderDetails) {
                foreach (['governorate', 'city', 'area'] as $location) {
                    $orders->orWhereHas($location, fn (Builder $q) => $text->whereAny($q, 'name_ar', 'name_en'));
                }
                foreach (['university', 'diploma', 'deliveryUniversity'] as $institution) {
                    $orders->orWhereHas($institution, fn (Builder $q) => $text->whereAny($q, 'name'));
                }
                $orders->orWhere(fn (Builder $q) => $text->whereAny($q, 'status', 'final_price_with_discount'));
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
