<?php

namespace App\Services\InventorySashes;

use App\Models\DiscountCode;
use App\Models\InventorySashes\Product;
use App\Models\Plan;
use App\Services\OrderPricingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WorkshopPricing
{
    public function code(?string $value, bool $lock = false): ?DiscountCode
    {
        if (blank($value)) {
            return null;
        }
        $code = DiscountCode::whereRaw('UPPER(discount_code) = ?', [mb_strtoupper(trim($value))])
            ->when($lock, fn ($q) => $q->lockForUpdate())->first();
        if (! $code || $code->availabilityError()) {
            throw ValidationException::withMessages(['code' => $code?->availabilityError() ?? 'كود الخصم غير موجود.']);
        }

        return $code;
    }

    public function count(DiscountCode $code): int
    {
        // The same code and plan ladder are used by notebooks, but the two queues never share a parcel.
        return DB::table('workshop_orders')->where('discount_code_id', $code->id)->where('is_group', true)->count();
    }

    public function cents($amount): int
    {
        return (int) round((float) $amount * 100);
    }

    public function previewDiscount(DiscountCode $code, bool $alreadyCounted = false, int $members = 1): array
    {
        $count = $code->is_group ? $this->count($code) : 0;
        $discount = $code->effectiveDiscount($alreadyCounted ? $count : $count + $members);

        return [
            'is_group' => $code->is_group, 'orders' => $count,
            'discount_type' => $discount['type'], 'discount_value' => $discount['value'],
        ];
    }

    public function unit(Product $product, array $line, bool $web): int
    {
        WorkshopStock::check($product->price !== null, 'سعر المنتج غير متوفر.');
        $price = $this->cents($product->price);
        $selected = [];
        foreach ($product->optionGroups as $group) {
            $id = (int) ($line['options'][$group->id] ?? 0);
            $choice = $group->values->find($id);
            WorkshopStock::check($choice || (! $id && ! $group->is_required), 'تحقق من خيار '.$group->name);
            if ($choice) {
                $price += $this->cents($choice->price_delta);
                $selected[] = $choice->id;
            }
        }
        WorkshopStock::check(! array_diff_key($line['options'] ?? [], $product->optionGroups->keyBy('id')->all()),
            'راجع خيارات المنتج.');
        $placements = $product->detailedQuestions->filter(fn ($q) => $q->is_placement
            && (! $q->show_when_value_id || in_array($q->show_when_value_id, $selected)));
        $used = $placements->filter(fn ($q) => filled($line['answers'][$q->id] ?? null))->count();
        WorkshopStock::check(! $web || $placements->isEmpty() || $used > 0 || WorkshopBlanks::plain($product, $line), 'اختر مكان تطريز واحدًا على الأقل.');
        $price += max(0, $used - 1) * $this->cents($product->extra_placement_price);
        WorkshopStock::check($price >= 0, 'تحقق من سعر المنتج.');

        return $price;
    }

    public function discount(int $subtotal, DiscountCode $code): int
    {
        $final = app(OrderPricingService::class)->calculatePriceWithDiscount($subtotal / 100, $code->id);

        return $subtotal - $this->cents($final);
    }

    /** Caller holds the code lock. Only unapproved orders move to the current tier. */
    public function reprice(DiscountCode $code): void
    {
        $count = $this->count($code);
        $cents = $this->cents($code->effectiveDiscount($count)['value']);
        $discount = "CASE WHEN subtotal_cents < $cents THEN subtotal_cents ELSE $cents END";
        $changing = DB::table('workshop_orders')->where('discount_code_id', $code->id)->where('is_group', true)
            ->whereNull('shipment_id')->whereNull('dispatched_at')->whereRaw("discount_cents <> $discount");
        $orders = (clone $changing)->orderBy('id')->lockForUpdate()->get(['id', 'subtotal_cents', 'discount_cents']);
        if ($orders->isEmpty()) {
            return;
        }

        $changes = $orders->mapWithKeys(fn ($order) => [$order->id => [
            'before' => $order->subtotal_cents - $order->discount_cents,
            'after' => max(0, $order->subtotal_cents - $cents),
        ]]);
        $changing->update(['discount_cents' => DB::raw($discount)]);
        DB::table('workshop_price_changes')->insert([
            'discount_code_id' => $code->id, 'active_count' => $count, 'discount_cents' => $cents,
            'changes' => json_encode($changes, JSON_THROW_ON_ERROR), 'created_at' => now(),
        ]);
    }

    public function review(DiscountCode $code): array
    {
        $count = $this->count($code);
        $plan = Plan::groupPlanFor($count, $code->plan);
        $discount = max(0, $this->cents($plan?->discount_price));
        $pending = DB::table('workshop_orders')->where('discount_code_id', $code->id)->where('is_group', true)
            ->whereNull('shipment_id')->whereNull('dispatched_at')->orderBy('id')
            ->get(['id', 'customer', 'subtotal_cents', 'discount_cents', 'agreed_cents', 'deposit_cents', 'deposit_paid']);
        $destination = WorkshopDelivery::destination([], $code);
        $revision = hash('sha256', json_encode([$code->id, $count, $plan?->id, $discount, $pending, $destination], JSON_THROW_ON_ERROR));

        return compact('count', 'plan', 'discount', 'pending', 'destination', 'revision');
    }

    public function approve(int $codeId, string $revision, int $actor, ?int $dispatchOrder = null): void
    {
        DB::transaction(function () use ($codeId, $revision, $actor, $dispatchOrder) {
            $code = DiscountCode::where('is_group', true)->lockForUpdate()->findOrFail($codeId);
            $this->reprice($code);
            $review = $this->review($code);
            WorkshopStock::check($review['pending']->isNotEmpty() && hash_equals($review['revision'], $revision),
                'تغيّرت الطلبات أو الأسعار أو العنوان. راجع الدفعة مجددًا قبل اعتمادها.');
            WorkshopStock::check((bool) $review['destination']['region'], 'أكمل عنوان الجامعة قبل اعتماد دفعة الشحن.');
            if ($dispatchOrder !== null) {
                // Fixed-rate groups can be confirmed directly by delivery, before contacting the carrier.
                $ids = $review['pending']->pluck('id');
                WorkshopStock::check(! Plan::hasRanges() && $ids->contains($dispatchOrder), 'راجع اعتماد المجموعة أولًا.');
                $members = DB::table('workshop_orders')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
                WorkshopDelivery::assertCollected($members);
            }
            $destination = json_encode($review['destination'], JSON_THROW_ON_ERROR);
            $id = DB::table('workshop_shipments')->insertGetId([
                'discount_code_id' => $codeId, 'approved_by' => $actor, 'approved_at' => now(),
                'active_count' => $review['count'], 'plan' => $review['plan']?->title,
                'discount_cents' => $review['discount'], 'destination' => $destination,
            ]);
            DB::table('workshop_orders')->whereIn('id', $review['pending']->pluck('id'))
                ->update(['shipment_id' => $id, 'destination' => $destination, 'address' => $review['destination']['address']]);
        }, 3);
    }
}
