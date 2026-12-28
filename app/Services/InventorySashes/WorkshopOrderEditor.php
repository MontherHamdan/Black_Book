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
        // Read hints before the transaction so the first stock and group counts see the locked data.
        $candidate = DB::table('workshop_orders')->find($id);
        abort_unless($candidate && ($actor->isAdmin() || $candidate->created_by === $actor->id), 403);
        $productIds = DB::table('workshop_lines')->where('order_id', $id)->pluck('product_id')
            ->merge(array_column($input['lines'], 'product_id'))->unique();
        $files = [];
        try {
            $obsolete = DB::transaction(function () use ($actor, $id, $input, $candidate, $productIds, &$files) {
                $code = $this->pricing->code($input['code'] ?? null, true);
                $oldGroup = $candidate->is_group && $candidate->discount_code_id !== $code?->id
                    ? DiscountCode::lockForUpdate()->findOrFail($candidate->discount_code_id) : null;
                $products = Product::whereIn('id', $productIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $order = DB::table('workshop_orders')->lockForUpdate()->find($id);
                $previous = DB::table('workshop_lines')->where('order_id', $id)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                WorkshopStock::check(self::editable($order), 'لا يمكن تعديل طلب بعد اعتماد دفعة الشحن أو إرساله للتوصيل.');
                WorkshopStock::check(hash_equals(self::revision($order, $previous), $input['revision']), 'تغيّر الطلب. افتح صفحة التعديل من جديد لمراجعة آخر نسخة.');

                $started = DB::table('workshop_units as u')->join('workshop_lines as l', 'l.id', 'u.line_id')
                    ->where('l.order_id', $id)->where('u.self_service', true)
                    ->where(fn ($q) => $q->whereNotNull('u.worker_id')->orWhere('u.step', '>', 0)->orWhereNotNull('u.picked_at'))
                    ->lockForUpdate()->pluck('l.product_id');
                $originalFiles = $previous->flatMap(fn ($line) => $this->paths((array) $line));
                $changes = [];
                foreach ($input['lines'] as $line) {
                    $key = $line['id'] ?? null;
                    $before = $key ? $previous->pull($key) : null;
                    WorkshopStock::check(! $key || $before, 'تحقق من بنود هذا الطلب.');
                    $product = $products->get($line['product_id']);
                    WorkshopStock::check((bool) $product, 'اختر منتجًا متاحًا.');
                    [$record, $route] = $this->orders->prepareLine($product, $line, false, true, $files, $before);
                    if ($started->contains($product->id)) {
                        WorkshopStock::check($before && $before->variant === $record['variant'] && $before->quantity === $record['quantity'],
                            'بدأ العمل على هذا المنتج، لا يمكن تغيير كميته أو إضافة قطع لنفس المنتج.');
                    }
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
                        $this->release($before, $record, $products[$record['product_id']]);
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
                if (! array_key_exists('second_phone', $input)) {
                    $input['second_phone'] = $order->second_phone;
                }
                $destination = WorkshopDelivery::destination($input, $code);
                if (json_decode($order->destination ?? '{}')->training ?? false) {
                    $destination['training'] = true;
                }
                DB::table('workshop_orders')->where('id', $id)->update([
                    'customer' => $input['customer'], 'phone' => $input['phone'], 'address' => $destination['address'],
                    ...array_intersect_key($input, array_flip(['email', 'student', 'second_phone'])),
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
                $payment = WorkshopPayment::fields($input, $subtotal - $discount, $order);
                if ($payment) {
                    DB::table('workshop_orders')->where('id', $id)->update($payment);
                }
                foreach (array_keys($variants) as $variant) {
                    $this->stock->cover($variant, $id, $actor->id);
                }
                foreach ($direct as [$lineId, $record, $route]) {
                    $this->orders->produceDirect($lineId, $record, $route, $actor->id);
                }

                WorkshopOrderStatus::sync([$id]);

                $kept = collect($changes)->flatMap(fn ($change) => $this->paths($change[1]));

                return $originalFiles->diff($kept)->values()->all();
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($files);
            throw $e;
        }
        if ($obsolete) {
            DB::afterCommit(fn () => Storage::disk('local')->delete($obsolete));
        }
    }

    private function paths(array $line): array
    {
        $images = json_decode($line['images'] ?? '[]', true);

        return array_filter([$line['attachment'], ...array_column($images, 'path')],
            fn ($path) => $path && dirname($path) === 'workshop');
    }

    private function instructionsChanged(object $before, array $after, Product $product): bool
    {
        if (trim($before->details ?? '') === $after['details']) {
            return false;
        }
        // Reworded sash prompts must not block adding a different item to an order in production.
        if ($product->wear_kind !== 'sash') {
            return true;
        }
        $original = WorkshopLineDetails::form($before, $product);
        $current = WorkshopLineDetails::form((object) ($after + ['id' => $before->id]), $product);

        return $original['options'] != $current['options']
            || $original['basic'] !== $current['basic'] || $original['answers'] !== $current['answers']
            || $original['details'] !== $current['details'];
    }

    /** Only return untouched blanks to inventory. Keep existing piece IDs and completed work. */
    private function release(object $before, ?array $after, ?Product $product = null): void
    {
        $same = $after && $before->variant === $after['variant'];
        if ($same && $before->work_route !== null) {
            $physical = function ($configuration) use ($product) {
                $data = json_decode($configuration ?? '{}', true);

                return WorkshopBlanks::physicalOptions($product, $data['options'] ?? [], $data['answers'] ?? []);
            };
            $same = $before->work_route === $after['work_route']
                && $physical($before->configuration) === $physical($after['configuration']);
        }
        $units = DB::table('workshop_units as u')->join('workshop_batches as b', 'b.id', 'u.batch_id')
            ->where('u.line_id', $before->id)->orderByDesc('u.id')->lockForUpdate()->get(['u.*', 'b.stock_steps', 'b.origin']);
        $undisturbed = $units->filter(fn ($u) => ! $u->worker_id && ! $u->report_id && ! $u->help_id
            && ! $u->picked_at && ! $u->bag_id && $u->step === ($u->self_service ? 0 : $u->stock_steps));
        $changed = ! $same || $this->instructionsChanged($before, $after, $product) || $before->attachment !== $after['attachment']
            || json_decode($before->images ?? '[]', true) != json_decode($after['images'] ?? '[]', true);
        if ($changed) {
            WorkshopStock::check($units->count() === $undisturbed->count(), 'بدأ العمل على «'.$before->label.'». يمكنك إضافة منتج جديد مع إبقاء تفاصيل القطع الحالية.');
        }
        if (! $after) {
            WorkshopStock::check(! DB::table('workshop_help')->where('line_id', $before->id)->exists(), 'لا يمكن حذف بند مرتبط بسجل المتابعة.');
        }
        $excess = $units->count() - ($same ? $after['quantity'] : 0);
        if ($excess > 0) {
            $direct = $undisturbed->where('self_service', true)->whereNull('location_id')->where('origin', '!=', 'order_cut')->take($excess);
            if ($direct->isNotEmpty()) {
                DB::table('workshop_units')->whereIn('id', $direct->pluck('id'))->delete();
                $excess -= $direct->count();
            }
            $release = $undisturbed->filter(fn ($unit) => $unit->location_id || $unit->origin === 'order_cut')
                ->sortBy(fn ($unit) => (int) (bool) $unit->blank_id)->take($excess);
            WorkshopStock::check($release->count() === $excess, 'تعذّر إرجاع قطع قيد التنفيذ للمخزون. راجع الكمية أو أضف بندًا آخر.');
            foreach ($release->groupBy('stock_steps') as $step => $units) {
                DB::table('workshop_units')->whereIn('id', $units->pluck('id'))
                    ->update(['line_id' => null, 'stage_id' => null, 'step' => $step, 'stock_pick' => false]);
            }
        }
    }
}
