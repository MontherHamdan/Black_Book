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

    /**
     * Use the same status for the dashboard, filters and order list. Count demand
     * separately so lines without stock still count and multiple units don't multiply it.
     */
    public function withProgress(Builder $orders): Builder
    {
        $demand = DB::table('workshop_lines')->groupBy('order_id')
            ->selectRaw('order_id, SUM(quantity) AS quantity');
        $units = DB::table('workshop_lines as l')->join('workshop_units as u', 'u.line_id', 'l.id')
            ->whereNull('u.stage_id')->groupBy('l.order_id')
            ->selectRaw('l.order_id, COUNT(*) AS ready, COUNT(u.picked_at) AS picked');

        $fixed = Schema::hasTable('plans') && ! Plan::hasRanges();
        $waiting = DB::table('workshop_orders as member')
            ->joinSub(clone $demand, 'wanted', 'wanted.order_id', 'member.id')
            ->leftJoinSub(clone $units, 'done', 'done.order_id', 'member.id')
            ->where('member.is_group', true)->whereRaw('COALESCE(done.picked, 0) <> wanted.quantity')->distinct();
        $pending = 'o.shipment_id IS NULL';
        if ($fixed) {
            $unfinished = (clone $waiting)->whereNull('member.shipment_id')->select('member.discount_code_id');
            $orders->leftJoinSub($unfinished, 'unfinished', 'unfinished.discount_code_id', 'o.discount_code_id');
            $pending = 'o.shipment_id IS NULL AND unfinished.discount_code_id IS NOT NULL';
        }
        $waiting->whereNotNull('member.shipment_id')->select('member.shipment_id');
        $orders->leftJoinSub($waiting, 'waiting', 'waiting.shipment_id', 'o.shipment_id')
            ->joinSub($demand, 'd', 'd.order_id', 'o.id')
            ->leftJoinSub($units, 'u', 'u.order_id', 'o.id')
            ->selectRaw("d.quantity, COALESCE(u.ready, 0) AS ready, COALESCE(u.picked, 0) AS picked,
                CASE WHEN o.dispatched_at IS NOT NULL THEN 'sent'
                     WHEN u.picked = d.quantity AND o.is_group = 1 AND (($pending) OR waiting.shipment_id IS NOT NULL) THEN 'group'
                     WHEN u.picked = d.quantity AND d.quantity > 0 THEN 'dispatch'
                     WHEN u.ready = d.quantity THEN 'collect'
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
                $web = $user === null;
                $checkout = $web || isset($input['code']) || isset($input['delivery_target']) || isset($input['expected_cents']);
                $code = $this->pricing->code($input['code'] ?? null, true);
                $ids = array_merge(array_column($input['lines'], 'product_id'), $input['gifts'] ?? []);
                $products = Product::whereIn('id', $ids)
                    ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $staff = $web ? null : DB::table('workshop_staff')->where('user_id', $user->id)->where('active', true)->lockForUpdate()->first();
                abort_unless($web || $user->isAdmin() || $staff?->sales, 403);
                $previous = DB::table('workshop_orders')->where('submission', $input['submission'])->lockForUpdate()->first();
                if ($previous) {
                    abort_unless($previous->created_by === $user?->id && (! $web || $previous->phone === $input['phone']), 403);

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
                    $variants[$record['variant']] = true;
                    if ($route['stock_steps'] === 0) {
                        $this->produceDirect($id, $record, $route, $user?->id);
                    }
                }
                if ($checkout) {
                    WorkshopStock::check(! $web || (count($wear) >= 1 && count($wear) <= 4), 'اختر من قطعة إلى أربع قطع تخرّج.');
                    $discount = 0;
                    if ($code?->is_group) {
                        // The newly inserted student is already in this count.
                        DB::table('workshop_orders')->where('id', $order)->update(['subtotal_cents' => $subtotal]);
                        $this->pricing->reprice($code);
                        $discount = DB::table('workshop_orders')->where('id', $order)->value('discount_cents');
                    } else {
                        $discount = $code ? $this->pricing->discount($subtotal, $code) : 0;
                        DB::table('workshop_orders')->where('id', $order)
                            ->update(['subtotal_cents' => $subtotal, 'discount_cents' => $discount]);
                    }
                    if (($web || isset($input['expected_cents'])) && (int) $input['expected_cents'] !== $subtotal - $discount) {
                        throw ValidationException::withMessages([
                            'expected_cents' => 'تغيّر السعر. راجع المجموع قبل تأكيد الطلب مجددًا.',
                        ]);
                    }
                }
                foreach ($variants as $variant => $_) {
                    $this->stock->allocate($variant);
                }

                return $order;
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($files);
            throw $e;
        }
    }

    /** Keep instructions, uploads, stock specification and unit pricing identical for entry and editing. */
    public function prepareLine(Product $product, array $line, bool $web, bool $checkout, array &$files, ?object $previous = null): array
    {
        $unit = $checkout ? $this->pricing->unit($product, $line, $web) : null;
        $spec = $this->stock->specification($product, $line);
        $route = $this->stock->recipe($product, $spec);
        $sameProduct = $previous && $previous->product_id === $product->id;
        $path = $sameProduct && empty($line['remove_attachment']) ? $previous->attachment : null;
        $retained = collect(json_decode($sameProduct ? ($previous->images ?? '[]') : '[]', true));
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
        foreach ($product->detailedQuestions as $question) {
            if ($question->show_when_value_id && ! in_array($question->show_when_value_id, $line['options'] ?? [])) {
                continue;
            }
            $value = $line['answers'][$question->id] ?? null;
            $allowsImage = in_array($question->answer_type, ['image', 'both']);
            $image = $path && $allowsImage;
            if (isset($line['images'][$question->id]) && $allowsImage) {
                $file = $line['images'][$question->id]->store('workshop', 'local');
                WorkshopStock::check((bool) $file, 'تعذّر حفظ الصورة.');
                $files[] = $file;
                $images[] = ['question_id' => $question->id, 'label' => $question->prompt, 'path' => $file];
                $image = true;
            } elseif ($allowsImage && empty($line['remove_images'][$question->id])) {
                $saved = $retained->first(fn ($item) => isset($item['question_id'])
                    ? $item['question_id'] === $question->id : $item['label'] === $question->prompt);
                if ($saved) {
                    $images[] = $saved;
                    $image = true;
                }
            }
            if ($checkout && $question->is_required && $question->answer_type === 'both') {
                WorkshopStock::check($image && filled($value), 'أكمل النص والصورة لحقل '.$question->prompt);
            }
            WorkshopStock::check(! $question->is_required || $image || ($question->answer_type !== 'image' && filled($value)), 'أكمل حقل '.$question->prompt);
            if (filled($value) && $question->answer_type !== 'image') {
                WorkshopStock::check($question->answer_type !== 'number' || (is_numeric($value) && $value > 0), 'تحقق من '.$question->prompt);
                $answers[$question->id] = $value;
                $details[] = $question->prompt.' • '.$value;
            }
        }

        $configuration = [
            'base_cents' => $checkout ? $this->pricing->cents($product->price) : null,
            'options' => array_filter($line['options'] ?? []),
            'basic' => $basic, 'answers' => $answers,
            'header' => implode("\n", $details),
        ];

        return [$spec + [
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
        $remaining = $record['quantity'] - DB::table('workshop_units')->where('line_id', $id)->count();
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
                && ! DB::table('workshop_reports')->where('location_id', $location)->where('status', 'pending')->exists(),
                'لا يمكن تغيير حجز موقع عليه قطع أو إنجازات بانتظار الاعتماد.');
            DB::table('workshop_locations')->where('id', $location)->update(['order_id' => $order]);
        }, 3);
    }

    public function pick(int $order, int $unit, int $actor): void
    {
        DB::transaction(function () use ($order, $unit, $actor) {
            $row = DB::table('workshop_orders')->where('id', $order)->lockForUpdate()->first();
            abort_unless($row && ! $row->dispatched_at, 404);
            $lines = DB::table('workshop_lines')->where('order_id', $order)->pluck('id');
            $done = DB::table('workshop_units')->where('id', $unit)->whereIn('line_id', $lines)
                ->whereNull('stage_id')->whereNull('picked_at')->whereNotNull('location_id')
                ->update(['picked_by' => $actor, 'picked_at' => now()]);
            WorkshopStock::check($done === 1, 'هذه القطعة غير متاحة للتجميع.');
        });
    }
}
