<?php

namespace App\Services\InventorySashes;

use App\Models\DiscountCode;
use App\Models\InventorySashes\Product;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class WorkshopOrderEditor
{
    public function __construct(private WorkshopOrders $orders, private WorkshopPricing $pricing, private WorkshopStock $stock) {}

    public static function editable(object $order): bool
    {
        return ! $order->shipment_id && ! $order->dispatched_at && ! $order->logestechs_order_id;
    }

    public static function revision(object $order, Collection $lines): string
    {
        $fields = (array) $order;
        unset($fields['creator']);

        return hash('sha256', json_encode([$fields, $lines->values()], JSON_THROW_ON_ERROR));
    }

    public function save(int $id, array $input, User $actor): void
    {
        $files = [];
        try {
            DB::transaction(function () use ($actor, $id, $input, &$files) {
                $candidate = DB::table('workshop_orders')->find($id);
                abort_unless($candidate && ($actor->isAdmin() || $candidate->created_by === $actor->id), 403);
                $code = $this->pricing->code($input['code'] ?? null, true);
                $oldGroup = $candidate->is_group && $candidate->discount_code_id !== $code?->id
                    ? DiscountCode::lockForUpdate()->findOrFail($candidate->discount_code_id) : null;
                $productIds = DB::table('workshop_lines')->where('order_id', $id)->pluck('product_id')
                    ->merge(array_column($input['lines'], 'product_id'))->unique();
                $products = Product::whereIn('id', $productIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $order = DB::table('workshop_orders')->lockForUpdate()->find($id);
                $previous = DB::table('workshop_lines')->where('order_id', $id)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                WorkshopStock::check(self::editable($order), 'لا يمكن تعديل طلب بعد اعتماد دفعة الشحن أو إرساله للتوصيل.');
                WorkshopStock::check(hash_equals(self::revision($order, $previous), $input['revision']), 'تغيّر الطلب. افتح صفحة التعديل من جديد لمراجعة آخر نسخة.');

                $changes = [];
                foreach ($input['lines'] as $line) {
                    $key = $line['id'] ?? null;
                    $before = $key ? $previous->pull($key) : null;
                    WorkshopStock::check(! $key || $before, 'تحقق من بنود هذا الطلب.');
                    $product = $products->get($line['product_id']);
                    WorkshopStock::check((bool) $product, 'اختر منتجًا متاحًا.');
                    [$record, $route] = $this->orders->prepareLine($product, $line, false, true, $files, $before);
                    $changes[] = [$before, $record, $route];
                }

                $variants = [];
                $direct = [];
                $subtotal = 0;
                foreach ($previous as $removed) {
                    $this->release($removed, null);
                    $variants[$removed->variant] = true;
                    DB::table('workshop_lines')->where('id', $removed->id)->delete();
                }
                foreach ($changes as [$before, $record, $route]) {
                    if ($before) {
                        $this->release($before, $record);
                        $variants[$before->variant] = true;
                        $lineId = $before->id;
                        DB::table('workshop_lines')->where('id', $lineId)->update($record);
                    } else {
                        $lineId = DB::table('workshop_lines')->insertGetId($record + ['order_id' => $id]);
                    }
                    $variants[$record['variant']] = true;
                    if ($route['stock_steps'] === 0) {
                        $direct[] = [$lineId, $record, $route];
                    }
                    $subtotal += $record['unit_cents'] * $record['quantity'];
                }

                $group = (bool) $code?->is_group;
                WorkshopStock::check($group || in_array($input['delivery_target'], ['home', 'university'], true), 'اختر مكان التوصيل.');
                $destination = WorkshopDelivery::destination($input, $code);
                if (json_decode($order->destination ?? '{}')->training ?? false) {
                    $destination['training'] = true;
                }
                DB::table('workshop_orders')->where('id', $id)->update([
                    'customer' => $input['customer'], 'phone' => $input['phone'], 'address' => $destination['address'],
                    'email' => $input['email'] ?? null, 'student' => $input['student'] ?? null,
                    'destination' => json_encode($destination, JSON_THROW_ON_ERROR),
                    'coupon' => $code?->discount_code, 'discount_code_id' => $code?->id, 'is_group' => $group,
                    'subtotal_cents' => $subtotal,
                    'discount_cents' => $group ? $order->discount_cents : ($code ? $this->pricing->discount($subtotal, $code) : 0),
                ]);
                if ($oldGroup) {
                    $this->pricing->reprice($oldGroup);
                }
                if ($group) {
                    $this->pricing->reprice($code);
                }
                $discount = DB::table('workshop_orders')->where('id', $id)->value('discount_cents');
                WorkshopStock::check($subtotal - $discount === (int) $input['expected_cents'], 'تغيّر السعر. راجع المجموع قبل حفظ التعديل.');
                foreach (array_keys($variants) as $variant) {
                    $this->stock->allocate($variant);
                }
                foreach ($direct as [$lineId, $record, $route]) {
                    $this->orders->produceDirect($lineId, $record, $route, $actor->id);
                }
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($files);
            throw $e;
        }
    }

    /** Only return untouched blanks to inventory. Keep existing piece IDs and completed work. */
    private function release(object $before, ?array $after): void
    {
        $same = $after && $before->variant === $after['variant'];
        $units = DB::table('workshop_units as u')->join('workshop_batches as b', 'b.id', 'u.batch_id')
            ->where('u.line_id', $before->id)->orderByDesc('u.id')->lockForUpdate()->get(['u.*', 'b.stock_steps']);
        $undisturbed = $units->filter(fn ($u) => ! $u->worker_id && ! $u->report_id && ! $u->help_id
            && ! $u->picked_at && $u->step === $u->stock_steps);
        $changed = ! $same || trim($before->details ?? '') !== $after['details'] || $before->attachment !== $after['attachment']
            || json_decode($before->images ?? '[]', true) != json_decode($after['images'] ?? '[]', true);
        if ($changed) {
            WorkshopStock::check($units->count() === $undisturbed->count(), 'بدأ العمل على «'.$before->label.'». يمكنك إضافة منتج جديد مع إبقاء تفاصيل القطع الحالية.');
        }
        if (! $after) {
            WorkshopStock::check(! DB::table('workshop_help')->where('line_id', $before->id)->exists(), 'لا يمكن حذف بند مرتبط بسجل المتابعة.');
        }
        $excess = $units->count() - ($same ? $after['quantity'] : 0);
        if ($excess > 0) {
            $release = $undisturbed->whereNotNull('location_id')->take($excess);
            WorkshopStock::check($release->count() === $excess, 'تعذّر إرجاع قطع قيد التنفيذ للمخزون. راجع الكمية أو أضف بندًا آخر.');
            DB::table('workshop_units')->whereIn('id', $release->pluck('id'))->update(['line_id' => null, 'stage_id' => null]);
        }
    }
}
