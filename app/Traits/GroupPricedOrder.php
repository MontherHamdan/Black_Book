<?php

namespace App\Traits;

use App\Models\DiscountCode;
use App\Services\GroupPricing;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

trait GroupPricedOrder
{
    public function save(array $options = [])
    {
        $ids = array_filter(array_unique([$this->discount_code_id, $this->getRawOriginal('discount_code_id')]));
        if (! $ids) return parent::save($options);
        return DB::transaction(function () use ($ids, $options) {
            $codes = DiscountCode::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            $pricing = app(GroupPricing::class);
            foreach ($codes as $code) {
                if ($this->isDirty('discount_code_id') && (int) $this->discount_code_id === (int) $code->id) {
                    $message = $code->availabilityError();
                    if ($message !== null) {
                        throw ValidationException::withMessages(['discount_code_id' => $message]);
                    }
                }
                if (! $code->is_group) continue;
                $savedOrder = $this->exists ? static::withTrashed()->lockForUpdate()->find($this->id) : null;
                $batchId = $savedOrder?->group_pricing_batch_id;
                if ($batchId === null && ! $pricing->managed($code)) continue;
                if ($this->exists && $this->isDirty('discount_code_id')
                    && (! ($options['confirmed_discount_change'] ?? false) || $batchId !== null || $savedOrder?->hasEnteredShipping())) {
                    throw ValidationException::withMessages(['discount_code_id' => 'لا يمكن نقل طلب المجموعة إلى كود آخر.']);
                }
                if ($batchId !== null) {
                    $this->forceFill(['group_pricing_batch_id' => $batchId])->syncOriginalAttribute('group_pricing_batch_id');
                    if ($this->isDirty(['final_price', 'final_price_with_discount']) || ($this->isDirty('customer_edit_enabled') && $this->customer_edit_enabled)
                        || ($this->isDirty('deleted_at') && $this->deleted_at === null)
                        || (in_array(strtolower((string) $this->getRawOriginal('status')), ['canceled', 'cancelled']) && ! $this->isCanceled())) {
                        throw ValidationException::withMessages(['group' => 'أسعار المجموعة مثبتة. لا يمكن تعديل السعر أو إعادة فتح الطلب.']);
                    }
                }
                if ($this->hasEnteredShipping()) {
                    $pricing->assertDispatchable($this);
                }
            }
            $saved = parent::save($options);
            foreach ($codes as $code) $pricing->reprice($code);
            if ($saved && $codes->contains(fn ($code) => $pricing->managed($code))) $this->refresh();
            return $saved;
        }, 3);
    }

    public function delete()
    {
        if (! $this->discount_code_id) return parent::delete();
        return DB::transaction(function () {
            $code = DiscountCode::lockForUpdate()->find($this->discount_code_id);
            $deleted = parent::delete();
            if ($code) app(GroupPricing::class)->reprice($code);
            return $deleted;
        }, 3);
    }
}
