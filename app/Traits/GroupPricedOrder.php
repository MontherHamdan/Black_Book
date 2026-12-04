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
                if (! $pricing->managed($code)) continue;
                if ($this->exists && $this->isDirty('discount_code_id')) {
                    throw ValidationException::withMessages(['discount_code_id' => 'لا يمكن نقل طلب المجموعة إلى كود آخر.']);
                }
                if (! $this->exists) $pricing->assertOpen($code);
                if ($code->group_locked_at && $this->exists) {
                    if ($this->isDirty(['final_price', 'final_price_with_discount']) || ($this->isDirty('customer_edit_enabled') && $this->customer_edit_enabled)
                        || ($this->isDirty('deleted_at') && $this->deleted_at === null)
                        || (in_array(strtolower((string) $this->getRawOriginal('status')), ['canceled', 'cancelled']) && ! $this->isCanceled())) {
                        throw ValidationException::withMessages(['group' => 'أسعار المجموعة مثبتة. لا يمكن تعديل السعر أو إعادة فتح الطلب.']);
                    }
                }
                if (in_array($this->status, ['shipping', 'out_for_delivery', 'Received']) || $this->logestechs_order_id) {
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
