<?php

namespace App\Services\InventorySashes;

use Illuminate\Support\Arr;

final class WorkshopPayment
{
    public const RULE = ['nullable', 'regex:/^\d{1,7}(?:\.\d{1,2})?$/D'];

    public static function total(object $order): int
    {
        return $order->agreed_cents ?? ($order->subtotal_cents - $order->discount_cents);
    }

    public static function due(object $order): int
    {
        return self::total($order) - (($order->deposit_paid ?? false) ? $order->deposit_cents : 0);
    }

    /** Each member may be shipped separately. Allocate the approved total in cents by order ID. */
    public static function allocateTotal(int $amount, array $prices, array $payments): array
    {
        WorkshopStock::check($amount >= array_sum(array_column($payments, 'deposit_cents')),
            'السعر الإجمالي أقل من مجموع العربون المسجّل. راجع السعر أو العربون.');
        $shares = [];
        $weight = array_sum($prices);
        if ($amount === $weight) {
            return $prices;
        }
        if (! $weight) {
            $prices = array_fill_keys(array_keys($prices), 1);
            $weight = count($prices);
        }

        // A deposit is a floor even when unpaid. Only due() deducts a paid deposit.
        do {
            $fixed = false;
            foreach ($prices as $id => $price) {
                $deposit = $payments[$id]['deposit_cents'] ?? 0;
                if ($deposit * $weight > $amount * $price) {
                    $shares[$id] = $deposit;
                    $amount -= $deposit;
                    $weight -= $price;
                    unset($prices[$id]);
                    $fixed = true;
                }
            }
        } while ($fixed);

        // Round cumulative shares so the last cent is neither lost nor charged twice.
        $cumulative = $allocated = 0;
        foreach ($prices as $id => $price) {
            $cumulative += $price;
            $target = $weight ? (int) round($amount * $cumulative / $weight) : 0;
            $shares[$id] = $target - $allocated;
            $allocated = $target;
        }

        return $shares;
    }

    /** A staff quote already includes any discount. Keep the catalog calculation for comparison. */
    public static function fields(array $input, int $catalog, ?object $previous = null): array
    {
        $fields = $previous ? Arr::only((array) $previous, ['agreed_cents', 'deposit_cents', 'deposit_paid']) : [];
        foreach (['agreed', 'deposit'] as $name) {
            if (array_key_exists($name, $input)) {
                $fields[$name.'_cents'] = filled($input[$name]) ? (int) round($input[$name] * 100) : null;
            }
        }
        if (isset($input['deposit_paid'])) {
            $fields['deposit_paid'] = (bool) $input['deposit_paid'];
        }
        $deposit = $fields['deposit_cents'] ?? 0;
        WorkshopStock::check(empty($fields['deposit_paid']) || $deposit > 0, 'أدخل قيمة العربون المدفوع.');
        WorkshopStock::check($deposit <= ($fields['agreed_cents'] ?? $catalog), 'العربون أكبر من سعر الطلب.');
        // A later group tier must never make a collected deposit exceed the agreed price.
        if (! empty($fields['deposit_paid'])) {
            $fields['agreed_cents'] ??= $catalog;
        }

        return $fields;
    }
}
