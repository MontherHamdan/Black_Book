<?php

namespace App\Http\Controllers\InventorySashes;

use App\Exports\WorkshopOrdersExport;
use App\Http\Controllers\Controller;
use App\Models\DiscountCode;
use App\Models\InventorySashes\Product;
use App\Models\Order;
use App\Models\Plan;
use App\Services\InventorySashes\WorkshopDelivery;
use App\Services\InventorySashes\WorkshopLineDetails;
use App\Services\InventorySashes\WorkshopOrderAssignments;
use App\Services\InventorySashes\WorkshopOrderEditor;
use App\Services\InventorySashes\WorkshopOrders;
use App\Services\InventorySashes\WorkshopOrderStages;
use App\Services\InventorySashes\WorkshopOrderStatus;
use App\Services\InventorySashes\WorkshopPayment;
use App\Services\InventorySashes\WorkshopPricing;
use App\Services\InventorySashes\WorkshopStock;
use App\Services\OrderDiscountDetails;
use App\Support\CustomerPhone;
use App\Support\OrderSearchText;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class WorkshopOrderController extends Controller
{
    public function __construct(private WorkshopOrders $orders, private OrderDiscountDetails $discounts) {}

    private function visible(Request $request): Builder
    {
        $p = $request->attributes->get('workshop');
        $orders = DB::table('workshop_orders as o')->leftJoin('users as creator', 'creator.id', 'o.created_by');
        if (! ($p['follow'] || $p['collect'] || $p['dispatch'] || $p['supervise'])) {
            $orders->where('o.created_by', $request->user()->id);
        }

        return $orders->select('o.*', 'creator.name as creator');
    }

    public function index(Request $request)
    {
        $filters = $this->filters($request);
        $visible = $this->visible($request);
        $filterProducts = Product::inDisplayOrder()->whereIn('id', (clone $visible)
            ->join('workshop_lines as line', 'line.order_id', 'o.id')->select('line.product_id'))->pluck('name', 'id');
        $codes = (clone $visible)->select('o.coupon')->whereNotNull('o.coupon')->distinct()->orderBy('o.coupon')->pluck('o.coupon');

        $creators = (clone $visible)->select('o.created_by', 'creator.name')->distinct()->orderBy('creator.name')->get();
        $hasFilters = collect($filters)->contains(fn ($value) => $value !== '' && $value !== 0);
        $pageSizes = [10, 25, 50, 100];
        $perPage = $request->integer('per_page', 25);
        $orders = $this->filteredOrders($visible, $filters, $request)
            ->paginate(in_array($perPage, $pageSizes, true) ? $perPage : 25)->withQueryString();

        $discountsByOrder = $this->discounts->forWorkshopOrders($orders->getCollection());
        $orderProducts = WorkshopOrders::productNames($orders->getCollection());

        return view('inventory_sashes.workshop.orders', compact(
            'orders', 'orderProducts', 'filters', 'filterProducts', 'codes', 'creators', 'hasFilters', 'pageSizes', 'discountsByOrder'
        ));
    }

    public function export(Request $request)
    {
        $filters = $this->filters($request);
        $orders = $this->filteredOrders($this->visible($request), $filters, $request);
        $p = $request->attributes->get('workshop');
        $contactOwner = $p['follow'] || $p['dispatch'] ? null : $request->user()->id;

        return (new WorkshopOrdersExport($orders, $contactOwner))->download();
    }

    private function filters(Request $request): array
    {
        $request->validateWithBag('orderFilters', [
            'created_by' => ['nullable', 'string', 'regex:/^(web|[1-9][0-9]*)$/D'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', ...($request->filled('date_from') ? ['after_or_equal:date_from'] : [])],
        ], [
            'created_by.*' => 'اختر موظفًا أو المتجر الإلكتروني.',
            'date_from.date_format' => 'تاريخ البداية غير صحيح.',
            'date_to.date_format' => 'تاريخ النهاية غير صحيح.',
            'date_to.after_or_equal' => 'تاريخ النهاية لازم يكون نفس تاريخ البداية أو بعده.',
        ]);

        $filters = [];
        foreach (['search', 'number', 'customer', 'phone', 'code', 'status', 'order_status', 'created_by', 'date_from', 'date_to'] as $key) {
            $value = $request->query($key);
            $filters[$key] = is_string($value) ? trim($value) : '';
        }
        if (! isset(WorkshopOrderStatus::options()[$filters['order_status']])) {
            $filters['order_status'] = '';
        }
        if (! isset(__('workshop.progress')[$filters['status']])) {
            $filters['status'] = '';
        }
        $filters['product_id'] = $request->integer('product_id');
        $filters['discount_code_id'] = $request->integer('discount_code_id');

        return $filters;
    }

    private function filteredOrders(Builder $orders, array $filters, Request $request): Builder
    {
        if ($filters['created_by'] === 'web') {
            $orders->whereNull('o.created_by');
        } elseif ($filters['created_by'] !== '') {
            $orders->where('o.created_by', $filters['created_by']);
        }
        if ($filters['order_status'] !== '') {
            $orders->where('o.status', $filters['order_status']);
        }
        if ($filters['date_from'] !== '') {
            $orders->where('o.created_at', '>=', $filters['date_from'].' 00:00:00');
        }
        if ($filters['date_to'] !== '') {
            $orders->where('o.created_at', '<', CarbonImmutable::parse($filters['date_to'])->addDay()->startOfDay());
        }
        if ($filters['product_id']) {
            // Match any line, but count all pieces when computing the order's status.
            $orders->whereExists(fn (Builder $lines) => $lines->selectRaw('1')->from('workshop_lines')
                ->whereColumn('order_id', 'o.id')->where('product_id', $filters['product_id']));
        }
        if ($filters['discount_code_id']) {
            $orders->where('o.discount_code_id', $filters['discount_code_id']);
        }
        foreach (['customer' => 'o.customer', 'code' => 'o.coupon'] as $key => $column) {
            if ($filters[$key] !== '') {
                (new OrderSearchText($orders, $filters[$key]))->whereAny($orders, $column);
            }
        }
        if ($filters['number'] !== '') {
            $number = CustomerPhone::asciiDigits($filters['number']);
            $orders->where('o.id', preg_match('/^#?\s*(\d+)$/D', $number, $match) ? $match[1] : 0);
        }
        if ($filters['phone'] !== '') {
            $orders->where(fn ($q) => $this->filterPhone($q, $filters['phone'], $request));
        }

        $this->quickSearch($orders, $filters['search'], $request);

        return $this->orders->withProgress($orders)
            ->when($filters['status'], fn ($q, $status) => $q->where('progress', $status))
            ->orderByRaw('CASE WHEN dispatched_at IS NULL THEN 0 ELSE 1 END')->orderByDesc('id');
    }

    private function quickSearch(Builder $orders, string $search, Request $request): void
    {
        if ($search === '') {
            return;
        }
        $digits = CustomerPhone::asciiDigits($search);
        if (preg_match('/^#\s*(\d+)$/D', $digits, $match)) {
            $orders->where('o.id', $match[1]);

            return;
        }

        $orders->where(function (Builder $q) use ($search, $digits, $request) {
            // Short numbers can be order IDs or numeric discount codes, not phone fragments.
            if (preg_match('/^\d{1,6}$/D', $digits)) {
                $q->where('o.id', $digits)->orWhere('o.coupon', $digits);

                return;
            }
            (new OrderSearchText($q, $search))->whereAny($q, 'o.customer', 'o.coupon');
            if (preg_match('/^[1-9]\d{6,18}$/D', $digits)) {
                $q->orWhere('o.id', $digits);
            }
            $q->orWhere(fn ($phone) => $this->filterPhone($phone, $search, $request));
        });
    }

    private function filterPhone(Builder $query, string $term, Request $request): void
    {
        $permissions = $request->attributes->get('workshop');
        if (! $permissions['follow'] && ! $permissions['dispatch']) {
            $query->where('o.created_by', $request->user()->id);
        }
        $digits = preg_replace('/[\s().-]/u', '', CustomerPhone::asciiDigits($term));
        if (! preg_match('/^\+?\d+$/D', $digits)) {
            $query->whereRaw('1 = 0');

            return;
        }

        $digits = preg_replace('/^(?:\+|00)?962(?=7)/', '0', $digits);
        $variants = [$digits];
        if (str_starts_with($digits, '07')) {
            $variants[] = '962'.substr($digits, 1);
        }
        $query->where(function (Builder $q) use ($variants) {
            foreach ($variants as $value) {
                foreach (['o.phone', 'o.second_phone'] as $column) {
                    $q->orWhereRaw("REPLACE(REPLACE(REPLACE(REPLACE(REPLACE($column, ' ', ''), '-', ''), '(', ''), ')', ''), '.', '') LIKE ?", ['%'.$value.'%']);
                }
            }
        });
    }

    public function createForm(WorkshopPricing $pricing)
    {
        $products = Product::with(['colors', 'optionGroups.values', 'questions', 'detailedQuestions', 'productionStages'])
            ->where('is_active', true)->inDisplayOrder()->get();
        $campuses = WorkshopDelivery::campuses();

        return view('inventory_sashes.workshop.order-create', compact('products', 'pricing', 'campuses'));
    }

    public function discount(Request $request, WorkshopPricing $pricing): JsonResponse
    {
        $data = $request->validate(['code' => 'required|string|max:255', 'order' => 'nullable|integer|min:1', 'members' => 'nullable|integer|min:1|max:100']);
        $current = isset($data['order']) ? $this->forEditing($data['order'], $request) : null;
        $code = $pricing->code($data['code']);
        $destination = $code->is_group ? WorkshopDelivery::destination([], $code) : [];
        $access = $request->attributes->get('workshop');

        return response()->json($pricing->previewDiscount($code, $current?->is_group && $current->discount_code_id === $code->id, (int) ($data['members'] ?? 1)) + [
            'group_address' => $destination['address'] ?? null,
            'group_phone' => $access['follow'] || $access['dispatch'] ? ($destination['phone'] ?? null) : null,
        ])->header('Cache-Control', 'private, no-store');
    }

    private function forEditing(int $id, Request $request): object
    {
        $order = DB::table('workshop_orders')->find($id);
        abort_unless($order && ($request->user()->isAdmin() || $order->created_by === $request->user()->id), 404);
        abort_unless(WorkshopOrderEditor::editable($order), 409, 'الطلب مرتبط بدفعة معتمدة أو خرج للتوصيل.');

        return $order;
    }

    public function edit(int $order, Request $request, WorkshopPricing $pricing)
    {
        $order = $this->forEditing($order, $request);
        $lines = DB::table('workshop_lines')->where('order_id', $order->id)->orderBy('id')->get();
        $products = Product::with(['colors', 'optionGroups.values', 'questions', 'detailedQuestions', 'productionStages'])
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $lines->pluck('product_id')))
            ->inDisplayOrder()->get()->keyBy('id');
        $revision = WorkshopOrderEditor::revision($order, $lines);
        $initialLines = $lines->map(fn ($line) => WorkshopLineDetails::form($line, $products[$line->product_id]))->all();
        $existingUploads = $lines->mapWithKeys(fn ($line) => [$line->id => [
            'product' => $line->product_id, 'files' => WorkshopLineDetails::uploads($line, $products[$line->product_id]),
        ]]);
        $campuses = WorkshopDelivery::campuses();
        $delivery = WorkshopDelivery::formDefaults($order);

        return view('inventory_sashes.workshop.order-create', compact('order', 'revision', 'products', 'pricing',
            'initialLines', 'existingUploads', 'campuses', 'delivery'));
    }

    public function update(int $order, Request $request, WorkshopOrderEditor $editor)
    {
        $this->forEditing($order, $request);
        $editor->save($order, $this->orderInput($request->all(), true), $request->user());

        return redirect()->route('workshop.order', $order)->with('success', 'تم حفظ التعديلات وتحديث سعر الطلب.');
    }

    private function orderInput(array $values, bool $editing = false): array
    {
        $rules = ['submission' => 'required|uuid', 'customer' => 'required|string|max:255', 'phone' => 'required|string|max:40',
            'second_phone' => 'nullable|string|max:40', 'agreed' => WorkshopPayment::RULE,
            'deposit' => WorkshopPayment::RULE, 'deposit_paid' => 'sometimes|boolean',
            'address' => 'exclude_if:delivery_target,university,college,group|nullable|required_without:delivery_target|string|max:250',
            'code' => 'nullable|required_if:delivery_target,group|string|max:255',
            'delivery_target' => 'nullable|in:home,university,college,group',
            'institution_id' => 'exclude_unless:delivery_target,university,college|required|integer|min:1',
            'expected_cents' => 'nullable|integer|min:0',
            'governorate_id' => 'exclude_unless:delivery_target,home|required|integer',
            'city_id' => 'exclude_unless:delivery_target,home|required|integer',
            'area_id' => 'exclude_unless:delivery_target,home|required|integer',
            'lines' => 'required|array|min:1|max:100',
            'lines.*.plain' => 'sometimes|boolean',
            'lines.*.basic' => 'sometimes|array', 'lines.*.basic.*' => 'nullable|string|max:500',
            'lines.*.images' => 'sometimes|array', 'lines.*.images.*' => 'nullable|image|mimes:png,jpeg,jpg,webp|max:10240',
            'lines.*.answers' => 'sometimes|array', 'lines.*.answers.*' => 'nullable|string|max:500',
            'lines.*.details' => 'nullable|string|max:4000', 'lines.*.attachment' => 'nullable|image|mimes:png,jpeg,jpg,webp|max:10240'];
        if ($editing) {
            unset($rules['submission']);
            $rules['expected_cents'] = 'required|integer|min:0';
            $rules['delivery_target'] = 'required|in:home,university,college,group';
            $rules += [
                'revision' => 'required|string|size:64',
                'email' => 'nullable|email|max:255', 'student' => 'nullable|string|max:255',
                'lines.*.id' => 'nullable|integer|min:1|distinct',
                'lines.*.remove_images' => 'sometimes|array', 'lines.*.remove_images.*' => 'boolean',
                'lines.*.remove_attachment' => 'sometimes|boolean',
            ];
        }
        foreach (WorkshopController::SPEC as $field => $rule) {
            $rules['lines.*.'.$field] = $rule;
        }
        $data = validator($values, $rules, [
            'institution_id.*' => 'اختر اسم الجامعة أو الكلية من القائمة.',
            'governorate_id.*' => 'اختر المحافظة.', 'city_id.*' => 'اختر المدينة.', 'area_id.*' => 'اختر الحي.',
        ])->validate();
        if (isset($data['institution_id'])) {
            // The storefront stores both kinds of campus under the university target.
            $data['institution_type'] = $data['delivery_target'];
            $data['delivery_target'] = 'university';
        }
        WorkshopStock::check(array_sum(array_column($data['lines'], 'quantity')) <= 10000, 'الحد الأقصى للطلب ١٠ آلاف قطعة.');
        return $data;
    }

    public function create(Request $request)
    {
        $id = $this->orders->create($this->orderInput($request->all()), $request->user());

        return redirect()->route('workshop.order', $id)->with('success', 'تم تسجيل الطلب رقم '.$id);
    }

    public function createSet(Request $request): JsonResponse
    {
        $parent = $request->validate([
            'submission' => 'required|uuid', 'name' => 'required|string|max:255',
            'confirmed' => 'accepted', 'approve_total' => 'sometimes|accepted',
            'total' => ['required_with:approve_total', ...WorkshopPayment::RULE],
            'member_count' => 'required|integer|min:2|max:100',
            'members' => 'required|array|min:2|max:100', 'members.*' => 'required|array',
            'members.*.confirmed' => 'accepted', 'members.*.expected_cents' => 'required|integer|min:0',
            'members.*.delivery_target' => 'required|in:home,group,university,college',
        ]);
        WorkshopStock::check(count($parent['members']) === (int) $parent['member_count'], 'لم تصل جميع الطلبات. قسّم الكشف وأعد المحاولة.');
        $members = [];
        foreach (array_values($request->all()['members']) as $i => $values) {
            // Use exactly the single-order rules, including uploaded files and delivery normalization.
            try {
                $values['submission'] = (string) \Illuminate\Support\Str::uuid();
                $members[] = $this->orderInput($values);
            } catch (\Illuminate\Validation\ValidationException $error) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'members.'.$i => 'طلب '.($i + 1).' · '.collect($error->errors())->flatten()->first(),
                ]);
            }
        }
        $id = $this->orders->createSet($parent, $members, $request->user());

        return response()->json(['url' => route('workshop.order', $id)]);
    }

    public function updateStatus(int $order, Request $request)
    {
        $permissions = $request->attributes->get('workshop');
        $current = $this->visible($request)->where('o.id', $order)->first();
        abort_unless($current && WorkshopOrders::canChangeStatus($current, $permissions, $request->user()->id), 404);
        $data = $request->validate([
            'status' => ['required', 'string', Rule::in(array_keys(WorkshopOrderStatus::manual($permissions)))],
            'previous_status' => ['required', 'string', Rule::in(array_keys(WorkshopOrderStatus::options()))],
        ], ['status.*' => 'اختر حالة طلب صحيحة.', 'previous_status.*' => 'حدّث الصفحة وجرّب من جديد.']);

        $status = DB::transaction(function () use ($data, $order) {
            $row = DB::table('workshop_orders')->where('id', $order);
            $previous = (clone $row)->lockForUpdate()->value('status');
            WorkshopStock::check($previous === $data['previous_status'], 'تغيّرت حالة الطلب. راجع الحالة الحالية وجرّب من جديد.');
            $row->update(['status' => $data['status']]);
            if ($data['status'] === Order::STATUS_PREPARING) {
                WorkshopOrderStatus::sync([$order]);

                return $row->value('status');
            }

            return $data['status'];
        }, 3);

        return back()->with('success', 'تم تحديث حالة الطلب #'.$order.' إلى «'.WorkshopOrderStatus::options()[$status]['label'].'».');
    }

    public function assign(int $order, Request $request, WorkshopOrderAssignments $assignments)
    {
        $data = $request->validate([
            'workers' => 'required|array',
            'workers.*' => 'nullable|integer|min:1',
        ]);
        $assignments->save($order, $data['workers']);

        return redirect()->route('workshop.order', $order)->with('success', 'تم حفظ توزيع الطلب.');
    }

    public function show(int $order, Request $request, WorkshopOrderAssignments $assignments, WorkshopStock $stock)
    {
        $order = $this->visible($request)->where('o.id', $order)->first();
        abort_unless($order, 404);
        $lines = DB::table('workshop_lines')->where('order_id', $order->id)->orderBy('id')->get();
        $units = DB::table('workshop_units as u')->leftJoin('production_stages as s', 'u.stage_id', 's.id')
            ->leftJoin('workshop_locations as p', 'u.location_id', 'p.id')->leftJoin('users as worker', 'u.worker_id', 'worker.id')
            ->leftJoin('users as picker', 'u.picked_by', 'picker.id')->whereIn('u.line_id', $lines->pluck('id'))->whereNull('u.withdrawal_id')
            ->orderBy('u.id')->get(['u.*', 's.name_ar', 'p.stand', 'p.shelf', 'worker.name as worker', 'picker.name as picker'])->groupBy('line_id');

        $shipment = $order->shipment_id ? DB::table('workshop_shipments')->find($order->shipment_id) : null;
        $access = $request->attributes->get('workshop');
        $members = collect();
        $revision = null;
        if ($order->is_group && ($access['dispatch'] || $access['follow'])) {
            $query = DB::table('workshop_orders as o')->select('o.id', 'o.customer', 'o.subtotal_cents', 'o.discount_cents', 'o.agreed_cents', 'o.deposit_cents', 'o.deposit_paid');
            if (! $shipment && ! Plan::hasRanges()) {
                $review = app(WorkshopPricing::class)->review(DiscountCode::findOrFail($order->discount_code_id));
                $revision = $review['revision'];
                $query->whereIn('o.id', $review['pending']->pluck('id'));
                $receiver = (object) $review['destination'];
            } elseif ($shipment) {
                $query->where('o.shipment_id', $shipment->id);
                $receiver = json_decode($shipment->destination);
            }
            if (isset($receiver)) {
                $members = $this->orders->withProgress($query)->orderBy('id')->get();
            }
        }
        $receiver ??= null;
        $set = $order->order_set_id ? DB::table('workshop_order_sets')->find($order->order_set_id) : null;
        $siblings = $set ? $this->visible($request)->where('o.order_set_id', $set->id)->orderBy('o.id')->get() : collect();

        $discount = $this->discounts->forWorkshopOrders(collect([$order]))[$order->id] ?? null;

        $products = Product::with(['colors.images', 'optionGroups.values', 'questions', 'detailedQuestions'])
            ->whereIn('id', $lines->pluck('product_id'))->get()->keyBy('id');
        $gallery = DB::table('product_media')->whereIn('product_id', $products->keys())->where('mime_type', 'like', 'image/%')
            ->orderBy('id')->get(['id', 'product_id'])->groupBy('product_id');
        $cards = $lines->mapWithKeys(fn ($line) => [$line->id => WorkshopLineDetails::card(
            $line, $products[$line->product_id], $gallery->get($line->product_id, [])
        )]);
        $canEdit = $access['admin'] || ($access['sales'] && $order->created_by === $request->user()->id);
        $editable = WorkshopOrderEditor::editable($order);

        $pieces = $units->collapse();
        $stages = new WorkshopOrderStages($lines, $pieces);
        $assignmentStages = $access['supervise'] && ! $order->dispatched_at
            ? $assignments->form($order->id, $stages->remaining, $pieces) : collect();
        $waiting = $lines->filter(fn ($line) => $line->quantity > $units->get($line->id, collect())->count());
        $coverage = $order->dispatched_at ? [] : $stock->lineCoverage($waiting->pluck('variant')->unique()->all());
        $statuses = $lines->mapWithKeys(fn ($line) => [$line->id => $stages->summary(
            $line, $units->get($line->id, collect()), $coverage[$line->id] ?? null, (bool) $order->dispatched_at
        )]);

        return view('inventory_sashes.workshop.order', compact('order', 'lines', 'units', 'shipment', 'assignmentStages', 'statuses',
            'set', 'siblings', 'members', 'receiver', 'revision', 'discount', 'cards', 'canEdit', 'editable'));
    }

    public function taskMedia(int $line, string $type, int $image, Request $request)
    {
        $item = DB::table('workshop_lines as l')
            ->join('workshop_units as u', 'u.line_id', 'l.id')
            ->join('stage_users as m', fn ($join) => $join->on('m.stage_id', 'u.stage_id')->on('m.user_id', 'u.worker_id'))
            ->where('l.id', $line)->where('u.worker_id', $request->user()->id)
            ->whereNull('u.report_id')->where(fn ($q) => $q->whereNull('u.help_id')->orWhere('u.self_service', true))
            ->first(['l.*']);
        abort_unless($item, 404);

        return $this->lineMedia($item, $type, $image);
    }

    public function media(int $line, string $type, int $image, Request $request)
    {
        $line = DB::table('workshop_lines')->find($line);
        abort_unless($line && $this->visible($request)->where('o.id', $line->order_id)->exists(), 404);

        return $this->lineMedia($line, $type, $image);
    }

    private function lineMedia(object $line, string $type, int $image)
    {
        $product = Product::with(['colors.images', 'optionGroups.values', 'questions', 'detailedQuestions'])->findOrFail($line->product_id);
        $values = WorkshopLineDetails::form($line, $product);
        $color = $product->colors->find($values['color']);
        $path = match ($type) {
            'product' => $color?->image_path ?: $product->main_image_path,
            'color' => $color?->images->find($image)?->path,
            'gallery' => DB::table('product_media')->where('product_id', $product->id)->where('id', $image)
                ->where('mime_type', 'like', 'image/%')->value('path'),
            'option' => $product->optionValues()->whereKey($image)->value('image_path'),
            'question' => $product->detailedQuestions->find($image)?->illustration_path,
            default => null,
        };
        $disk = Storage::disk('local');
        abort_unless($path && $disk->exists($path), 404);
        $headers = ['Cache-Control' => 'private, no-cache', 'X-Content-Type-Options' => 'nosniff'];
        if (str_contains($path, '/demo/') && str_ends_with($path, '.svg')) {
            $svg = $disk->get($path);
            $trim = $product->optionGroups->firstWhere('display', 'swatch');
            $thread = $trim?->values->find($values['options'][$trim->id] ?? null)?->hex;
            if ($type === 'product' && $thread && preg_match('/^#[0-9a-f]{6}$/iD', $thread)) {
                $svg = str_replace('#D6A33E', $thread, $svg);
            }

            return response($svg, 200, $headers + ['Content-Type' => 'image/svg+xml']);
        }

        return $disk->response($path, null, $headers);
    }

    public function shipment(int $shipment): JsonResponse
    {
        $batch = DB::table('workshop_shipments')->find($shipment, ['destination']);
        abort_unless($batch, 404);

        // A code can have several shipments. Use only the membership and address fixed at approval.
        $orders = DB::table('workshop_orders')->where('shipment_id', $shipment)->orderBy('id')
            ->get(['id', 'customer', 'coupon', 'subtotal_cents', 'discount_cents', 'agreed_cents', 'deposit_cents', 'deposit_paid']);
        abort_if($orders->isEmpty(), 404);
        $members = $orders->map(fn ($order) => [
            'id' => $order->id,
            'name' => $order->customer,
            'amount_cents' => WorkshopPayment::due($order),
            'url' => route('workshop.order', $order->id),
        ]);

        $destination = json_decode($batch->destination, true, flags: JSON_THROW_ON_ERROR);

        return response()->json([
            'code' => $orders->first()->coupon,
            'address' => $destination['address'],
            'orders' => $members,
            'total_cents' => $members->sum('amount_cents'),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function attachment(int $line, Request $request)
    {
        $line = DB::table('workshop_lines')->where('id', $line)->first();
        abort_unless($line, 404);
        $p = $request->attributes->get('workshop');
        $own = DB::table('workshop_units')->where('line_id', $line->id)->where('worker_id', $request->user()->id)->exists();
        abort_unless($own || (array_filter($p) && $this->visible($request)->where('o.id', $line->order_id)->exists()), 403);

        $path = $line->attachment;
        if ($request->has('image')) {
            $images = json_decode($line->images ?? '[]', true);
            $path = $images[$request->integer('image')]['path'] ?? null;
        }
        abort_unless($path, 404);

        return Storage::disk('local')->response($path, null, ['Cache-Control' => 'private, no-store']);
    }

    public function locations(Request $request, WorkshopStock $inventory)
    {
        $search = $request->query('search');
        if (is_string($search) && trim($search) !== '') {
            return $this->locateOrders($request, trim($search), $inventory);
        }

        $places = DB::table('workshop_locations')->orderBy('stand')->orderBy('shelf')->get();
        $orders = DB::table('workshop_orders')->whereNull('dispatched_at')->orderBy('id')->pluck('id');
        $stock = DB::table('workshop_units as u')->join('workshop_batches as b', 'b.id', 'u.batch_id')
            ->leftJoin('workshop_lines as l', 'l.id', 'u.line_id')->leftJoin('production_stages as s', 's.id', 'u.stage_id')
            ->leftJoin('workshop_sewing_runs as r', 'r.id', 'u.sewing_run_id')
            ->leftJoin('workshop_blank_profiles as bp', 'bp.id', 'u.blank_id')
            ->whereNotNull('u.location_id')->whereNull('u.picked_at')->whereNull('u.withdrawal_id')
            ->groupBy('u.location_id', 'b.label', 'r.id', 'r.label', 'bp.label', 'l.order_id', 'l.label', 's.name_ar', 'u.stock_pick')
            ->selectRaw('u.location_id, r.id AS sewing_run_id, COALESCE(bp.label, r.label, l.label, b.label) AS label,
                l.order_id, s.name_ar, u.stock_pick, COUNT(*) as qty')->get()->groupBy('location_id');

        return view('inventory_sashes.workshop.locations', compact('places', 'orders', 'stock'));
    }

    private function locateOrders(Request $request, string $search, WorkshopStock $inventory)
    {
        $query = $this->visible($request);
        $this->quickSearch($query, $search, $request);
        $matches = $query->select('o.id', 'o.customer', 'o.phone', 'o.created_by', 'o.coupon', 'o.status', 'o.dispatched_at')
            ->orderByRaw('CASE WHEN o.dispatched_at IS NULL THEN 0 ELSE 1 END')->orderByDesc('o.id')
            ->paginate(10)->appends(['search' => $search]);

        $lines = DB::table('workshop_lines')->whereIn('order_id', $matches->pluck('id'))->orderBy('id')
            ->get(['id', 'order_id', 'label', 'quantity', 'variant']);
        $open = $lines->whereIn('order_id', $matches->whereNull('dispatched_at')->pluck('id'));
        // A picked unit retains its old location. Keep it separate even if only part of a shelf was picked.
        $pieces = DB::table('workshop_units as u')
            ->leftJoin('workshop_locations as p', 'p.id', 'u.location_id')
            ->leftJoin('production_stages as s', 's.id', 'u.stage_id')
            ->leftJoin('users as worker', 'worker.id', 'u.worker_id')
            ->whereIn('u.line_id', $open->pluck('id'))->whereNull('u.withdrawal_id')
            ->groupBy('u.line_id', 'p.stand', 'p.shelf', 's.name_ar', 'worker.name', 'u.help_id', 'u.report_id', 'u.self_service', 'u.bag_id', 'u.stock_pick')
            ->groupByRaw('u.picked_at IS NOT NULL')
            ->select('u.line_id', 'p.stand', 'p.shelf', 's.name_ar as stage', 'worker.name as worker', 'u.help_id', 'u.report_id', 'u.self_service', 'u.bag_id', 'u.stock_pick')
            ->selectRaw('COUNT(*) AS quantity, COUNT(u.picked_at) AS picked, MIN(u.id) AS first_unit')
            ->orderBy('first_unit')->get()->groupBy('line_id');

        $waiting = $open->filter(fn ($line) => $line->quantity > $pieces->get($line->id, collect())->sum('quantity'));
        $coverage = $inventory->lineCoverage($waiting->pluck('variant')->unique()->all());
        $lines = $lines->groupBy('order_id');

        return view('inventory_sashes.workshop.locations', compact('search', 'matches', 'lines', 'pieces', 'coverage'));
    }

    public function location(Request $request)
    {
        $this->orders->location($request->validate(['stand' => 'required|string|max:80', 'shelf' => 'nullable|string|max:80',
            'kind' => 'required|in:plain,embroidered', 'order_id' => 'nullable|integer|min:1']));

        return back()->with('success', 'تم حفظ الموقع.');
    }

    public function reserve(int $location, Request $request)
    {
        $request->validate(['order_id' => 'nullable|integer|min:1']);
        $this->orders->reserve($location, $request->integer('order_id') ?: null);

        return back()->with('success', 'تم تحديث تخصيص الموقع.');
    }

    public function collect(int $order, Request $request)
    {
        $this->orders->pick($order, null, $request->user()->id);

        return back()->with('success', 'تم تجميع الطلب وخصم القطع السادة المحجوزة من المخزون.');
    }

    public function pick(int $order, int $unit, Request $request)
    {
        $this->orders->pick($order, $unit, $request->user()->id);

        return back()->with('success', 'تم تجميع القطعة.');
    }

    public function cancelWaybill(int $order, Request $request, WorkshopDelivery $delivery)
    {
        $data = $request->validate(['waybill' => 'required|string|max:80']);
        $delivery->cancel($order, $data['waybill'], $request->user()->id);

        return back()->with('success', 'أُلغيت البوليصة. الطلبات جاهزة لإعادة الشحن.');
    }

    public function waybill(int $order, WorkshopDelivery $delivery)
    {
        return redirect()->away($delivery->print($order));
    }

    public function dispatch(int $order, Request $request, WorkshopDelivery $delivery)
    {
        $request->validate(['revision' => 'nullable|string|size:64']);
        $delivery->dispatch($order, $request->user()->id, $request->input('revision'));

        return back()->with('success', 'خرج الطلب للتوصيل.');
    }
}
