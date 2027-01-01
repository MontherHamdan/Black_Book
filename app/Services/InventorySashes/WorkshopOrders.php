<?php

namespace App\Services\InventorySashes;

use App\Models\InventorySashes\Product;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class WorkshopOrders
{
    public function __construct(private WorkshopStock $stock, private WorkshopPricing $pricing) {}

    public static function canChangeStatus(object $order, array $permissions, int $actor): bool
    {
        return $permissions['collect'] || $permissions['follow'] || ($permissions['sales'] && $order->created_by === $actor);
    }

    /** An order can be fully picked while the rest of its shipping group is still pending. */
    public function withProgress(Builder $orders): Builder
    {
        $totals = WorkshopOrderStatus::totals();
        $fixed = Schema::hasTable('plans') && ! Plan::hasRanges();
        $waiting = DB::table('workshop_orders as member')
            ->joinSub(clone $totals, 'pieces', 'pieces.order_id', 'member.id')
            ->where('member.is_group', true)->where('pieces.all_picked', 0)->distinct();
        $pending = 'o.shipment_id IS NULL';
        if ($fixed) {
            $unfinished = (clone $waiting)->whereNull('member.shipment_id')->select('member.discount_code_id');
            $orders->leftJoinSub($unfinished, 'unfinished', 'unfinished.discount_code_id', 'o.discount_code_id');
            $pending = 'o.shipment_id IS NULL AND unfinished.discount_code_id IS NOT NULL';
        }
        $waiting->whereNotNull('member.shipment_id')->select('member.shipment_id');
        $orders->leftJoinSub($waiting, 'waiting', 'waiting.shipment_id', 'o.shipment_id')
            ->joinSub($totals, 'pieces', 'pieces.order_id', 'o.id')
            ->selectRaw("pieces.quantity, pieces.ready, pieces.picked,
                CASE WHEN o.dispatched_at IS NOT NULL THEN 'sent'
                     WHEN pieces.all_picked = 1 AND o.is_group = 1 AND (($pending) OR waiting.shipment_id IS NOT NULL) THEN 'group'
                     WHEN pieces.all_picked = 1 AND pieces.quantity > 0 THEN 'dispatch'
                     WHEN pieces.all_ready = 1 THEN 'collect'
                     ELSE 'preparing' END AS progress");

        return DB::query()->fromSub($orders, 'orders_with_progress');
    }

    /** One list of products per order, including all lines when filtering by a single product. */
    public static function productNames(Collection $orders): Collection
    {
        return DB::table('workshop_lines as l')->join('products as p', 'p.id', 'l.product_id')
            ->whereIn('l.order_id', $orders->pluck('id'))
            ->groupBy('l.order_id', 'p.id', 'p.name', 'p.order_display')
            ->orderByRaw('p.order_display IS NULL')->orderBy('p.order_display')->orderBy('p.id')
            ->get(['l.order_id', 'p.name'])->groupBy('order_id')
            ->map(fn ($lines) => $lines->pluck('name')->join('، '));
    }

    public function create(array $input, ?User $user): int
    {
        $files = [];
        try {
            return DB::transaction(function () use ($input, $user, &$files) {
                return $this->persist($input, $user, $files);
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($files);
            throw $e;
        }
    }

    /** One commit for the parent, all students, files and allocations. No phantom billable parent. */
    public function createSet(array $parent, array $members, User $actor): int
    {
        $files = [];
        try {
            return DB::transaction(function () use ($parent, $members, $actor, &$files) {
                $inserted = DB::table('workshop_order_sets')->insertOrIgnore([
                    'submission' => $parent['submission'], 'name' => $parent['name'],
                    'created_by' => $actor->id, 'confirmed_at' => now(),
                ]);
                $set = DB::table('workshop_order_sets')->where('submission', $parent['submission'])->lockForUpdate()->sole();
                abort_unless($set->created_by === $actor->id, 403);
                if (! $inserted) {
                    return DB::table('workshop_orders')->where('order_set_id', $set->id)->min('id');
                }
                $code = $this->pricing->code($members[0]['code'] ?? null, true);
                $inputs = [];
                foreach ($members as $member) {
                    WorkshopStock::check(($member['code'] ?? null) === ($members[0]['code'] ?? null), 'اختر كوداً واحداً للطلب الرئيسي.');
                    $id = $this->persist($member, $actor, $files, $set->id);
                    $inputs[$id] = $member;
                }
                // Apply the final tier once, after the complete set has been inserted.
                if ($code?->is_group) {
                    $this->pricing->reprice($code);
                }
                $prices = $payments = [];
                $rows = DB::table('workshop_orders')->where('order_set_id', $set->id)->orderBy('id')->get();
                foreach ($rows as $i => $row) {
                    $input = $inputs[$row->id];
                    $discount = $code && ! $code->is_group ? $this->pricing->discount($row->subtotal_cents, $code) : $row->discount_cents;
                    $catalog = $row->subtotal_cents - $discount;
                    WorkshopStock::check($catalog === (int) $input['expected_cents'], 'تغيّر سعر الطلب '.($i + 1).'، راجع السعر والكود.');
                    $payment = WorkshopPayment::fields($input, $catalog);
                    $prices[$row->id] = $payment['agreed_cents'] ?? $catalog;
                    $payments[$row->id] = $payment + ['discount_cents' => $discount];
                }
                if (isset($parent['total'])) {
                    $amount = $this->pricing->cents($parent['total']);
                    if (! empty($parent['approve_total'])) {
                        $shares = WorkshopPayment::allocateTotal($amount, $prices, $payments);
                        DB::table('workshop_order_sets')->where('id', $set->id)->update([
                            'approved_total_cents' => $amount,
                            'confirmed_prices' => json_encode($prices, JSON_THROW_ON_ERROR),
                        ]);
                        foreach ($shares as $id => $share) {
                            $payments[$id]['agreed_cents'] = $share;
                        }
                    } else {
                        WorkshopStock::check($amount === array_sum($prices), 'اعتمد السعر الإجمالي من الملخّص لحفظه مع فرق السعر.');
                    }
                }
                foreach ($payments as $id => $payment) {
                    DB::table('workshop_orders')->where('id', $id)->update($payment);
                }

                return $rows->first()->id;
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($files);
            throw $e;
        }
    }

    private function persist(array $input, ?User $user, array &$files, ?int $setId = null): int
    {
        $web = $user === null;
        $checkout = $web || isset($input['code']) || isset($input['delivery_target']) || isset($input['expected_cents'])
            || isset($input['agreed']) || isset($input['deposit']) || ! empty($input['deposit_paid']);
        $code = $this->pricing->code($input['code'] ?? null, true);
        $ids = array_merge(array_column($input['lines'], 'product_id'), $input['gifts'] ?? []);
        $products = Product::whereIn('id', $ids)
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $staff = $web ? null : DB::table('workshop_staff')->where('user_id', $user->id)->where('active', true)->lockForUpdate()->first();
        abort_unless($web || $user->isAdmin() || $staff?->sales, 403);
        $previous = DB::table('workshop_orders')->where('submission', $input['submission'])->lockForUpdate()->first();
        if ($previous) {
            abort_unless($previous->created_by === $user?->id && (! $web || (
                $previous->phone === $input['phone'] && $previous->customer_id === ($input['customer_id'] ?? null)
            )), 403);

            return $previous->id;
        }
        $meta = [];
        if ($checkout) {
            $group = $code?->is_group ?? false;
            WorkshopStock::check($group || in_array($input['delivery_target'] ?? null, ['home', 'university'], true),
                'اختر عنوان التوصيل أو أدخل كود المجموعة.');
            $destination = WorkshopDelivery::destination($input, $code);
            $input['address'] = $destination['address'];
            $gifts = [];
            foreach ($input['gifts'] ?? [] as $gift) {
                $product = $products->get($gift);
                WorkshopStock::check($product?->is_active && $product->product_type === 'accessory', 'راجع اختيار الهدايا.');
                $gifts[] = ['id' => $product->id, 'name' => $product->name];
            }
            $meta = [
                'destination' => json_encode($destination, JSON_THROW_ON_ERROR), 'email' => $input['email'] ?? null,
                'student' => $input['student'] ?? null, 'gifts' => json_encode($gifts, JSON_THROW_ON_ERROR),
                'discount_code_id' => $code?->id, 'is_group' => $group, 'coupon' => $code?->discount_code,
            ];
        }
        if ($web) {
            $meta['customer_id'] = $input['customer_id'] ?? null;
        } else {
            $meta['second_phone'] = $input['second_phone'] ?? null;
            if ($setId) {
                $meta['order_set_id'] = $setId;
                $meta['member_confirmed_at'] = now();
            }
        }
        $subtotal = 0;
        $wear = [];
        $order = DB::table('workshop_orders')->insertGetId($meta + [
            'customer' => $input['customer'], 'phone' => $input['phone'], 'address' => $input['address'],
            'submission' => $input['submission'], 'created_by' => $user?->id, 'created_at' => now(),
            'commission_fils' => $staff?->sales && $staff->pay_type !== 'salary' ? $staff->order_fils : 0,
        ]);
        $variants = [];
        foreach ($input['lines'] as $line) {
            $product = $products->get($line['product_id']);
            WorkshopStock::check((bool) $product, 'اختر منتجًا متاحًا.');
            if ($web) {
                WorkshopStock::check(in_array($product->product_type, Product::TYPES, true), 'المنتج غير متاح في المتجر.');
                if ($product->product_type === 'graduation_wear') {
                    WorkshopStock::check(! isset($wear[$product->id]) && (int) $line['quantity'] === 1, 'راجع قطع التخرج المختارة.');
                    $wear[$product->id] = true;
                }
            }
            [$record, $route] = $this->prepareLine($product, $line, $web, $checkout, $files);
            $subtotal += $record['unit_cents'] * $record['quantity'];
            $id = DB::table('workshop_lines')->insertGetId($record + ['order_id' => $order]);
            if ($route['stock_steps'] === 0) {
                $this->produceDirect($id, $record, $route, $user?->id);
            } else {
                $variants[$record['variant']] = true;
            }
        }
        if ($checkout) {
            WorkshopStock::check(! $web || (count($wear) >= 1 && count($wear) <= 4), 'اختر من قطعة إلى أربع قطع تخرّج.');
            $discount = 0;
            if ($code?->is_group && ! $setId) {
                // The newly inserted student is already in this count.
                DB::table('workshop_orders')->where('id', $order)->update(['subtotal_cents' => $subtotal]);
                $this->pricing->reprice($code);
                $discount = DB::table('workshop_orders')->where('id', $order)->value('discount_cents');
            } else {
                $discount = $code && ! $setId ? $this->pricing->discount($subtotal, $code) : 0;
                DB::table('workshop_orders')->where('id', $order)
                    ->update(['subtotal_cents' => $subtotal, 'discount_cents' => $discount]);
            }
            if (! $setId && ($web || isset($input['expected_cents'])) && (int) $input['expected_cents'] !== $subtotal - $discount) {
                throw ValidationException::withMessages([
                    'expected_cents' => 'تغيّر السعر. راجع المجموع قبل تأكيد الطلب مجددًا.',
                ]);
            }
            if (! $web && ! $setId) {
                $fields = WorkshopPayment::fields($input, $subtotal - $discount);
                if ($fields) {
                    DB::table('workshop_orders')->where('id', $order)->update($fields);
                }
            }
        }
        foreach ($variants as $variant => $_) {
            $this->stock->cover($variant, $order, $user?->id);
        }

        WorkshopOrderStatus::sync([$order]);

        return $order;
    }

    /** Keep instructions, uploads, stock specification and unit pricing identical for entry and editing. */
    public function prepareLine(Product $product, array $line, bool $web, bool $checkout, array &$files, ?object $previous = null): array
    {
        $plain = WorkshopBlanks::plain($product, $line);
        if ($plain) {
            foreach ($product->detailedQuestions->where('is_placement', true) as $field) {
                WorkshopStock::check(blank($line['answers'][$field->id] ?? null), 'اختر التطريز لإضافة كتابة على المنتج.');
            }
        }
        $unit = $checkout ? $this->pricing->unit($product, $line, $web) : null;
        $spec = $this->stock->specification($product, $line);
        $route = $this->stock->recipe($product, $spec, legacy: $previous && $previous->work_route === null);
        $workRoute = null;
        if (isset($route['origin'])) {
            $steps = json_decode($route['recipe'], true, flags: JSON_THROW_ON_ERROR);
            $stages = DB::table('production_stages')->whereIn('id', array_column($steps, 'stage_id'))->get()->keyBy('id');
            if ($plain) {
                $steps = array_values(array_filter($steps, fn ($step) => ! WorkshopOrderStages::role($stages[$step['stage_id']])));
            }
            // Collection is performed by picking the order, not a second packing job.
            $last = end($steps);
            $sewn = collect($steps)->contains(fn ($step) => ($step['stock_after'] ?? true)
                && WorkshopBlanks::sewing($stages[$step['stage_id']]));
            if (count($steps) > 1 && WorkshopOrderStages::assembly($stages[$last['stage_id']])
                && ($sewn || empty($last['stock_after']))) {
                array_pop($steps);
            }
            WorkshopStock::check((bool) $steps, 'حدّد مراحل تجهيز المنتج السادة أولًا.');
            $route['recipe'] = json_encode($steps, JSON_THROW_ON_ERROR);
            $workRoute = json_encode(array_slice($steps, $route['stock_steps']), JSON_THROW_ON_ERROR);
        }
        if ($previous && $previous->variant === $spec['variant']
            && (bool) (json_decode($previous->configuration ?? '{}', true)['plain'] ?? false) === $plain) {
            $workRoute = $previous->work_route;
        }
        $sameProduct = $previous && $previous->product_id === $product->id;
        $path = $sameProduct && empty($line['remove_attachment']) ? $previous->attachment : null;
        $retained = $sameProduct ? array_combine(WorkshopLineDetails::imageKeys($previous, $product),
            json_decode($previous->images ?? '[]', true)) : [];
        $basic = $answers = [];
        if (isset($line['attachment'])) {
            $path = $line['attachment']->store('workshop', 'local');
            WorkshopStock::check((bool) $path, 'تعذّر حفظ الصورة.');
            $files[] = $path;
        }
        $details = [];
        $images = [];
        if ($checkout || isset($line['basic'])) {
            foreach ($product->questions as $question) {
                $value = $line['basic'][$question->id] ?? null;
                WorkshopStock::check(filled($value), 'أكمل حقل '.$question->prompt);
                $basic[$question->id] = $value;
                $details[] = $question->prompt.' • '.$value;
            }
        }
        foreach ($product->optionGroups->where('display', 'swatch') as $group) {
            $value = $group->values->find((int) ($line['options'][$group->id] ?? 0));
            WorkshopStock::check($value || ! $group->is_required, 'اختر '.$group->name);
            if ($value) {
                $details[] = $group->name.' • '.$value->name;
            }
        }
        $simple = $product->wear_kind === 'sash' && ! $product->detailedQuestions
            ->contains(fn ($q) => str_contains($q->prompt, 'بالعرض') && filled($line['answers'][$q->id] ?? null));
        foreach ($product->detailedQuestions as $question) {
            if ($plain && ($question->is_placement || $question->answer_type === 'image' && ! $question->is_required)) {
                continue;
            }
            if ($question->show_when_value_id && ! in_array($question->show_when_value_id, $line['options'] ?? [])) {
                continue;
            }
            $value = $line['answers'][$question->id] ?? null;
            $prompt = $simple ? WorkshopLineDetails::side($question->prompt, $web) : $question->prompt;
            $allowsImage = in_array($question->answer_type, ['image', 'both']);
            $image = $path && $allowsImage;
            if (isset($line['images'][$question->id]) && $allowsImage) {
                $file = $line['images'][$question->id]->store('workshop', 'local');
                WorkshopStock::check((bool) $file, 'تعذّر حفظ الصورة.');
                $files[] = $file;
                $images[] = ['question_id' => $question->id, 'label' => $question->prompt, 'path' => $file];
                $image = true;
            } elseif ($allowsImage && empty($line['remove_images'][$question->id])) {
                if (isset($retained[$question->id])) {
                    $images[] = $retained[$question->id];
                    $image = true;
                }
            }
            if ($checkout && $question->is_required && $question->answer_type === 'both') {
                WorkshopStock::check($image && filled($value), 'أكمل النص والصورة لحقل '.$question->prompt);
            }
            WorkshopStock::check(! $question->is_required || $image || ($question->answer_type !== 'image' && filled($value)), 'أكمل حقل '.$prompt);
            if (filled($value) && $question->answer_type !== 'image') {
                WorkshopStock::check($question->answer_type !== 'number' || (is_numeric($value) && $value > 0), 'تحقق من '.$question->prompt);
                $answers[$question->id] = $value;
                $details[] = $prompt.' • '.$value;
            }
        }

        foreach ($retained as $key => $saved) {
            if (str_starts_with($key, 'old-') && empty($line['remove_images'][$key])) {
                $images[] = $saved;
            }
        }
        $configuration = [
            'plain' => $plain, 'simple_sides' => $simple,
            'base_cents' => $checkout ? $this->pricing->cents($product->price) : null,
            'options' => array_filter($line['options'] ?? []),
            'basic' => $basic, 'answers' => $answers,
            'header' => implode("\n", $details),
        ];

        return [$spec + [
            'work_route' => $workRoute,
            'quantity' => (int) $line['quantity'], 'unit_cents' => $unit,
            'configuration' => json_encode($configuration, JSON_THROW_ON_ERROR),
            'images' => $images ? json_encode($images, JSON_THROW_ON_ERROR) : null,
            'details' => trim($configuration['header']."\n".($line['details'] ?? '')), 'attachment' => $path,
        ], $route];
    }

    public function produceDirect(int $id, array $record, array $route, ?int $actor): void
    {
        $spec = array_intersect_key($record, array_flip(['product_id', 'variant', 'label', 'options']));
        $this->stock->allocate($spec['variant']);
        $remaining = $this->stock->lineShortages([$spec['variant']])[$id] ?? 0;
        if ($remaining > 0) {
            $this->stock->batch($spec, $route, $remaining, $actor, Str::uuid()->toString(), $id);
        }
    }

    public function location(array $data): int
    {
        return DB::transaction(function () use ($data) {
            $shelf = $data['shelf'] ?? '';
            $order = $data['order_id'] ?? null;
            if ($order) {
                WorkshopStock::check(DB::table('workshop_orders')->where('id', $order)->whereNull('dispatched_at')->lockForUpdate()->exists(),
                    'اختر طلبًا لم يخرج للتوصيل.');
            }
            $stand = DB::table('workshop_locations')->where('stand', $data['stand'])->lockForUpdate()->get();
            WorkshopStock::check($stand->isEmpty() || ($shelf !== '' && ! $stand->contains('shelf', '')), 'الستاند محجوز بالكامل أو يحتوي رفوفًا.');
            WorkshopStock::check(! $stand->contains('shelf', $shelf), 'هذا الرف مسجّل مسبقًا.');
            return DB::table('workshop_locations')->insertGetId(['stand' => $data['stand'], 'shelf' => $shelf,
                'kind' => $data['kind'], 'order_id' => $order]);
        }, 3);
    }

    public function reserve(int $location, ?int $order): void
    {
        DB::transaction(function () use ($location, $order) {
            if ($order) {
                WorkshopStock::check(DB::table('workshop_orders')->where('id', $order)->whereNull('dispatched_at')->lockForUpdate()->exists(),
                    'اختر طلبًا مفتوحًا.');
            }
            $place = DB::table('workshop_locations')->where('id', $location)->lockForUpdate()->first();
            abort_unless($place, 404);
            WorkshopStock::check(! DB::table('workshop_units')->where('location_id', $location)->whereNull('picked_at')->whereNull('withdrawal_id')->exists()
                && ! DB::table('workshop_reports')->where('location_id', $location)->where('status', 'pending')->whereNull('forwarded_at')->exists(),
                'لا يمكن تغيير حجز موقع عليه قطع أو إنجازات بانتظار الاعتماد.');
            DB::table('workshop_locations')->where('id', $location)->update(['order_id' => $order]);
        }, 3);
    }

    public function pick(int $order, ?int $unit, int $actor): void
    {
        DB::transaction(function () use ($order, $unit, $actor) {
            $row = DB::table('workshop_orders')->where('id', $order)->lockForUpdate()->first();
            abort_unless($row && ! $row->dispatched_at, 404);
            $lines = DB::table('workshop_lines')->where('order_id', $order)->pluck('id');
            if ($unit === null || DB::table('workshop_lines')->where('order_id', $order)->whereNotNull('work_route')->exists()) {
                WorkshopStock::check((bool) WorkshopOrderStatus::totals()->where('order_id', $order)->first()?->all_ready,
                    'يبدأ التجميع بعد اكتمال جميع منتجات الطلب.');
            }
            $done = DB::table('workshop_units')->when($unit !== null, fn ($query) => $query->where('id', $unit))->whereIn('line_id', $lines)
                ->whereNull('stage_id')->whereNull('withdrawal_id')->whereNull('picked_at')->whereNotNull('location_id')
                ->update(['picked_by' => $actor, 'picked_at' => now()]);
            if ($unit === null) {
                WorkshopStock::check($done > 0 && WorkshopOrderStatus::totals()->where('order_id', $order)->value('all_picked'),
                    'تأكد من مواقع القطع ومن أن الطلب لم يُجمع مسبقًا.');
            } else {
                WorkshopStock::check($done === 1, 'هذه القطعة غير متاحة للتجميع.');
            }
            WorkshopOrderStatus::sync([$order]);
        });
    }
}
