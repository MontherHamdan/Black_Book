<?php

namespace App\Services;

use App\Models\DiscountCode;
use App\Models\Order;
use App\Models\Plan;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderDiscountChange
{
    public function __construct(private OrderPricingService $pricing, private GroupPricing $groupPricing) {}

    public function update(Order $order, array $attributes, bool $preview = false): ?array
    {
        $sourceId = $order->discount_code_id === null ? null : (int) $order->discount_code_id;
        $targetId = array_key_exists('discount_code_id', $attributes)
            ? ($attributes['discount_code_id'] === null ? null : (int) $attributes['discount_code_id'])
            : $sourceId;
        $expectedSourceId = Arr::pull($attributes, 'original_discount_code_id', $sourceId);
        $confirmation = Arr::pull($attributes, 'discount_confirmation');
        $codeIds = array_values(array_unique(array_filter([$sourceId, $targetId])));

        return DB::transaction(function () use ($order, $attributes, $preview, $sourceId, $targetId,
            $expectedSourceId, $confirmation, $codeIds) {
            // Checkout, shipment and plan changes also take the code locks before touching orders.
            $codes = $codeIds
                ? DiscountCode::whereKey($codeIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id')
                : new Collection;
            $current = Order::lockForUpdate()->findOrFail($order->id);
            if ((int) $current->discount_code_id !== (int) $sourceId || (int) $expectedSourceId !== (int) $sourceId) {
                throw ValidationException::withMessages(['discount_code_id' => 'تغيّر كود خصم الطلب. حدّث الصفحة قبل التعديل.']);
            }

            if ($sourceId === $targetId) {
                if ($confirmation !== null) {
                    throw ValidationException::withMessages(['discount_confirmation' => 'لم يعد هناك تغيير يحتاج تأكيدًا. حدّث الصفحة.']);
                }
                if (! $preview) $current->update($attributes);

                return null;
            }

            $target = $codes->get($targetId);
            $this->validateChange($current, $targetId, $target);
            $review = $this->review($current, $target, $codes->filter(fn (DiscountCode $code) => $code->is_group));
            if ($preview) return $review;

            if ($review['confirmation'] !== null && ! hash_equals($review['confirmation'], $confirmation ?? '')) {
                throw ValidationException::withMessages([
                    'discount_confirmation' => 'راجع المعاينة الحالية وأكّدها قبل الحفظ. قد يكون عدد الطلبات أو السعر تغيّر.',
                ]);
            }

            unset($attributes['final_price']);
            $attributes['final_price_with_discount'] = $review['price_after'];
            $current->fill($attributes);
            $current->customer_edit_version++;
            $current->save(['confirmed_discount_change' => true]);

            return null;
        }, 3);
    }

    private function validateChange(Order $order, ?int $targetId, ?DiscountCode $target): void
    {
        $error = match (true) {
            $order->group_pricing_batch_id !== null => 'تم تثبيت أسعار الدفعة. لا يمكن تغيير كود خصم الطلب.',
            $order->hasEnteredShipping() => 'لا يمكن تغيير كود الخصم بعد إصدار البوليصة أو خروج الطلب للتوصيل.',
            $order->final_price === null || (float) $order->final_price < 0 => 'احفظ السعر الشامل للطلب أولًا ثم غيّر كود الخصم.',
            $targetId !== null && ! $target => 'كود الخصم غير موجود.',
            default => $target?->availabilityError(),
        };
        if ($error !== null) throw ValidationException::withMessages(['discount_code_id' => $error]);
    }

    private function review(Order $order, ?DiscountCode $target, Collection $groupCodes): array
    {
        $base = (float) $order->final_price;
        $groups = [];
        $groupChanges = [];
        if ($groupCodes->isNotEmpty()) {
            $ladder = Plan::ladder();
            foreach ($groupCodes->loadMissing('plan') as $code) {
                $joining = $target?->is($code) ?? false;
                $members = $code->orders()->notCanceled()->orderBy('id')->lockForUpdate()->get();
                $otherOrders = $members->except([$order->id]);
                $countAfter = $otherOrders->count() + ($joining && ! $order->isCanceled() ? 1 : 0);
                $discountAfter = max(0, (float) (Plan::groupPlanFor($countAfter, $code->plan, $ladder)?->discount_price ?? 0));
                $changes = $ladder->isNotEmpty() ? $this->groupPricing->priceChanges($otherOrders, $discountAfter) : [];
                $groups[$code->id] = [
                    'name' => $code->code_name ?: $code->discount_code,
                    'joining' => $joining,
                    'count_before' => $members->count(),
                    'count_after' => $countAfter,
                    'discount_before' => max(0, (float) (Plan::groupPlanFor($members->count(), $code->plan, $ladder)?->discount_price ?? 0)),
                    'discount_after' => $discountAfter,
                    'other_prices_changed' => count($changes),
                ];
                $groupChanges[$code->id] = [$members->modelKeys(), $changes];
            }
        }

        $review = [
            'price_before' => $order->pricingSummary()['applied_price'],
            'price_after' => $target?->is_group
                ? round(max(0, $base - $groups[$target->id]['discount_after']), 2)
                : $this->pricing->calculatePriceWithDiscount($base, $target?->id),
            'groups' => array_values($groups),
            'order_delivery' => $groups ? $this->deliverySummary($order) : null,
            'group_delivery' => $target?->is_group ? $this->deliverySummary($target) : null,
        ];
        $review['confirmation'] = $groups ? hash_hmac('sha256', json_encode([
            $order->id, $order->discount_code_id, $target?->id, $base, $review, $groupChanges,
        ], JSON_THROW_ON_ERROR), (string) config('app.key')) : null;

        return $review;
    }

    private function deliverySummary(Order|DiscountCode $entry): string
    {
        $isOrder = $entry instanceof Order;
        $university = $isOrder
            ? ($entry->delivery_target === 'university' ? $entry->deliveryUniversity : null)
            : $entry->university;
        $location = $university?->name ?: implode('، ', array_filter([
            $entry->governorate?->name_ar, $entry->city?->name_ar, $entry->area?->name_ar,
            $isOrder ? $entry->address : null,
        ]));

        return implode(' · ', array_filter([
            $location,
            $isOrder ? $entry->delivery_number_one : $entry->user_phone_number,
            $entry->delivery_number_two,
        ]));
    }
}
