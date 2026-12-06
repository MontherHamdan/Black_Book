<?php

namespace App\Services;

use App\Models\DiscountCode;
use App\Models\Order;
use App\Traits\LogesTechsIntegration;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GroupDispatch
{
    use LogesTechsIntegration;

    public function __construct(private GroupPricing $pricing) {}

    public function preview(Order $order): array
    {
        abort_unless($order->isGroupOrder(), 404);
        $members = $this->batchOrders($order)->get();
        $reason = $this->blockedReason($order, $members);

        return [
            'group_name' => $order->discountCode->code_name ?: $order->discountCode->discount_code,
            'orders' => $members->map(fn (Order $member) => [
                'id' => $member->id,
                'name' => $member->username_ar ?: $member->username_en,
                'status' => $member->status,
                'ready' => $member->status === Order::STATUS_PRINTED && ! $member->hasEnteredShipping(),
            ])->all(),
            'message' => $reason,
            'confirmation' => $reason === null ? $this->revision($order, $members) : null,
        ];
    }

    public function dispatch(Order $candidate, ?string $confirmation): array
    {
        abort_unless($confirmation, 409, 'راجع قائمة طلبات الدفعة وأكّد إرسالها من صفحة إدارة التوصيل.');

        // Flat-price groups get a durable batch before contacting the carrier, for safe retries.
        if ($candidate->group_pricing_batch_id === null) {
            $confirmation = $this->withLockedBatch($candidate, function (Order $order, Collection $members) use ($confirmation) {
                $this->assertConfirmed($order, $members, $confirmation);
                $this->pricing->prepareDispatch($order);

                return $this->revision($order, $this->batchOrders($order)->lockForUpdate()->get());
            });
        }

        // Hold the same code and order locks used by checkout and pricing until the shipment is recorded.
        return $this->withLockedBatch($candidate, function (Order $order, Collection $members) use ($confirmation) {
            $this->assertConfirmed($order, $members, $confirmation);
            $referenceOrderId = Order::withTrashed()->where('group_pricing_batch_id', $order->group_pricing_batch_id)
                ->where('discount_code_id', $order->discount_code_id)->min('id');
            $shipment = $this->dispatchOrderToLogesTechs($order, $members, 'ORD-'.$referenceOrderId);

            abort_unless($shipment['success'], 422, $shipment['message'] ?? 'تعذّر إصدار بوليصة الشحن.');
            $waybill = $shipment['data']['id'] ?? null;
            abort_unless((is_string($waybill) || is_int($waybill)) && trim((string) $waybill) !== '', 422,
                'لم ترجع شركة التوصيل رقم بوليصة. راجع الشحنة قبل إعادة المحاولة.');

            Order::whereKey($members->modelKeys())->update([
                'status' => Order::STATUS_OUT_FOR_DELIVERY,
                'logestechs_order_id' => $waybill,
                'dispatched_at' => now(),
            ]);

            return ['order_ids' => $members->modelKeys(), 'logestechs_order_id' => (string) $waybill];
        });
    }

    private function batchOrders(Order $order): Builder
    {
        return $order->shipmentGroup()
            ->when($order->group_pricing_batch_id === null, fn (Builder $query) => $query->notDispatched())
            ->orderBy('id');
    }

    private function blockedReason(Order $order, Collection $members): ?string
    {
        if (! $members->contains('id', $order->id)) {
            return 'الطلب المحدد ليس ضمن طلبات الدفعة الفعّالة.';
        }
        if ($members->contains(fn (Order $member) => $member->status !== Order::STATUS_PRINTED)) {
            return 'لازم تكون حالة كل طلبات الدفعة «تمت الطباعة» قبل الإرسال.';
        }
        if ($members->contains(fn (Order $member) => $member->hasEnteredShipping())) {
            return 'يوجد طلب في الدفعة مرتبط بشحنة سابقة. راجع البوليصة قبل الإرسال.';
        }

        try {
            $this->pricing->assertDispatchable($order);
        } catch (ValidationException $error) {
            return $error->errors()['status'][0];
        }

        return null;
    }

    private function revision(Order $order, Collection $members): string
    {
        return hash('sha256', json_encode([
            $order->id,
            $members->map(fn (Order $member) => $member->getRawOriginal())->all(),
        ], JSON_THROW_ON_ERROR));
    }

    private function assertConfirmed(Order $order, Collection $members, string $confirmation): void
    {
        $reason = $this->blockedReason($order, $members);
        abort_if($reason !== null, 422, $reason);
        abort_unless(hash_equals($this->revision($order, $members), $confirmation), 409,
            'تغيّرت الدفعة منذ المعاينة. راجع الطلبات وأكّد من جديد.');
    }

    private function withLockedBatch(Order $candidate, Closure $action): mixed
    {
        return DB::transaction(function () use ($candidate, $action) {
            $code = DiscountCode::lockForUpdate()->findOrFail($candidate->discount_code_id);
            $order = Order::lockForUpdate()->findOrFail($candidate->id);
            abort_unless($code->is_group && (int) $order->discount_code_id === $code->id, 409,
                'تغيّر كود خصم الطلب. حدّث الصفحة وراجع الدفعة.');
            $order->setRelation('discountCode', $code);

            return $action($order, $this->batchOrders($order)->lockForUpdate()->get());
        });
    }
}
