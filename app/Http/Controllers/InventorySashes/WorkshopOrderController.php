<?php

namespace App\Http\Controllers\InventorySashes;

use App\Http\Controllers\Controller;
use App\Models\DiscountCode;
use App\Models\InventorySashes\Product;
use App\Models\Plan;
use App\Services\InventorySashes\WorkshopPricing;
use App\Services\InventorySashes\WorkshopDelivery;
use App\Services\InventorySashes\WorkshopOrders;
use App\Services\InventorySashes\WorkshopStock;
use App\Services\OrderDiscountDetails;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class WorkshopOrderController extends Controller
{
    public function __construct(private WorkshopOrders $orders, private OrderDiscountDetails $discounts) {}

    private function visible(Request $request)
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
        $products = $request->attributes->get('workshop')['sales']
            ? Product::with(['colors', 'optionGroups.values', 'detailedQuestions'])->where('is_active', true)->inDisplayOrder()->get() : collect();
        $term = $request->query('search', $request->query('number'));
        $search = is_string($term) ? trim($term) : '';
        $status = $request->query('status');
        if (! in_array($status, ['preparing', 'collect', 'group', 'dispatch', 'sent'], true)) {
            $status = null;
        }
        $visible = $this->visible($request);
        $couponId = $request->integer('discount_code_id');
        if ($couponId) {
            $visible->where('o.discount_code_id', $couponId);
        }
        if ($search !== '') {
            $id = ltrim($search, '#');
            if (ctype_digit($id) && ($request->filled('number') || str_starts_with($search, '#') || strlen($id) < 7)) {
                $visible->where('o.id', (int) $id);
            } else {
                $permissions = $request->attributes->get('workshop');
                $visible->where(function ($query) use ($request, $permissions, $search) {
                    $query->where('o.customer', 'like', '%'.$search.'%')->orWhere('o.coupon', $search)
                        ->orWhere(function ($phone) use ($request, $permissions, $search) {
                            if (! $permissions['follow'] && ! $permissions['dispatch']) {
                                $phone->where('o.created_by', $request->user()->id);
                            }
                            $phone->where('o.phone', 'like', '%'.$search.'%');
                        });
                });
            }
        }
        $orders = $this->orders->withProgress($visible)
            ->when($status, fn ($q) => $q->where('progress', $status))
            ->orderByRaw('CASE WHEN dispatched_at IS NULL THEN 0 ELSE 1 END')->orderByDesc('id')
            ->paginate(25)->withQueryString();

        $discountsByOrder = $this->discounts->forWorkshopOrders($orders->getCollection());

        return view('inventory_sashes.workshop.orders', compact('products', 'orders', 'search', 'status', 'couponId', 'discountsByOrder'));
    }

    public function create(Request $request)
    {
        $rules = ['submission' => 'required|uuid', 'customer' => 'required|string|max:255', 'phone' => 'required|string|max:40',
            'address' => 'nullable|required_without:delivery_target|string|max:250',
            'code' => 'nullable|required_if:delivery_target,group|string|max:255',
            'delivery_target' => 'nullable|in:home,group',
            'governorate_id' => 'nullable|integer', 'city_id' => 'nullable|integer', 'area_id' => 'nullable|integer', 'lines' => 'required|array|min:1|max:100',
            'lines.*.answers' => 'sometimes|array', 'lines.*.answers.*' => 'nullable|string|max:500',
            'lines.*.details' => 'nullable|string|max:4000', 'lines.*.attachment' => 'nullable|image|mimes:png,jpeg,jpg,webp|max:10240'];
        foreach (WorkshopController::SPEC as $field => $rule) {
            $rules['lines.*.'.$field] = $rule;
        }
        $data = $request->validate($rules);
        WorkshopStock::check(array_sum(array_column($data['lines'], 'quantity')) <= 10000, 'الحد الأقصى للطلب ١٠ آلاف قطعة.');
        $id = $this->orders->create($data, $request->user());

        return redirect()->route('workshop.order', $id)->with('success', 'تم تسجيل الطلب رقم '.$id);
    }

    public function show(int $order, Request $request)
    {
        $order = $this->visible($request)->where('o.id', $order)->first();
        abort_unless($order, 404);
        $lines = DB::table('workshop_lines')->where('order_id', $order->id)->orderBy('id')->get();
        $units = DB::table('workshop_units as u')->leftJoin('production_stages as s', 'u.stage_id', 's.id')
            ->leftJoin('workshop_locations as p', 'u.location_id', 'p.id')->leftJoin('users as worker', 'u.worker_id', 'worker.id')
            ->leftJoin('users as picker', 'u.picked_by', 'picker.id')->whereIn('u.line_id', $lines->pluck('id'))
            ->orderBy('u.id')->get(['u.*', 's.name_ar', 'p.stand', 'p.shelf', 'worker.name as worker', 'picker.name as picker'])->groupBy('line_id');

        $shipment = $order->shipment_id ? DB::table('workshop_shipments')->find($order->shipment_id) : null;
        $access = $request->attributes->get('workshop');
        $members = collect();
        $revision = null;
        if ($order->is_group && ($access['dispatch'] || $access['follow'])) {
            $query = DB::table('workshop_orders as o')->select('o.id', 'o.customer', 'o.subtotal_cents', 'o.discount_cents');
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

        $discount = $this->discounts->forWorkshopOrders(collect([$order]))[$order->id] ?? null;

        return view('inventory_sashes.workshop.order', compact('order', 'lines', 'units', 'shipment', 'members', 'receiver', 'revision', 'discount'));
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

    public function locations()
    {
        $places = DB::table('workshop_locations')->orderBy('stand')->orderBy('shelf')->get();
        $orders = DB::table('workshop_orders')->whereNull('dispatched_at')->orderBy('id')->pluck('id');
        $stock = DB::table('workshop_units as u')->join('workshop_batches as b', 'b.id', 'u.batch_id')
            ->leftJoin('workshop_lines as l', 'l.id', 'u.line_id')->leftJoin('production_stages as s', 's.id', 'u.stage_id')
            ->whereNotNull('u.location_id')->whereNull('u.picked_at')
            ->groupBy('u.location_id', 'b.label', 'l.order_id', 's.name_ar')
            ->selectRaw('u.location_id, b.label, l.order_id, s.name_ar, COUNT(*) as qty')->get()->groupBy('location_id');

        return view('inventory_sashes.workshop.locations', compact('places', 'orders', 'stock'));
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
