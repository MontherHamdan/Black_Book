<?php

namespace App\Http\Controllers\InventorySashes;

use App\Http\Controllers\Controller;
use App\Models\DiscountCode;
use App\Models\Plan;
use App\Services\InventorySashes\WorkshopPricing;
use App\Services\OrderDiscountDetails;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WorkshopGroupController extends Controller
{
    public function __construct(private OrderDiscountDetails $discounts) {}

    public function index()
    {
        $counts = DB::table('workshop_orders')->whereNotNull('discount_code_id')->groupBy('discount_code_id')
            ->selectRaw('discount_code_id, COUNT(*) AS orders_count,
                SUM(CASE WHEN is_group = 1 AND shipment_id IS NULL AND dispatched_at IS NULL THEN 1 ELSE 0 END) AS pending_group_orders_count');
        $discountCodes = DiscountCode::with(['plan', 'university', 'governorate', 'city', 'area'])
            ->leftJoinSub($counts, 'counts', 'counts.discount_code_id', 'discount_codes.id')
            ->selectRaw('discount_codes.*, COALESCE(counts.orders_count, 0) AS orders_count,
                COALESCE(counts.pending_group_orders_count, 0) AS pending_group_orders_count')
            ->orderByDesc('discount_codes.id')->get();
        $ladder = Plan::ladder();
        $details = $discountCodes->mapWithKeys(fn ($code) => [
            $code->id => $this->discounts->forWorkshopCode($code, (int) $code->orders_count, $ladder),
        ]);
        $plans = Plan::orderBy('title')->get(['id', 'title']);

        return view('admin.discount-codes.index', compact('discountCodes', 'details', 'plans') + ['discountPrefix' => 'workshop.']);
    }

    public function show(int $code, WorkshopPricing $pricing)
    {
        $group = DiscountCode::where('is_group', true)->findOrFail($code);
        $shipments = DB::table('workshop_shipments as s')->join('workshop_orders as o', 'o.shipment_id', 's.id')
            ->where('s.discount_code_id', $code)->groupBy('s.id', 's.approved_at', 's.plan')
            ->selectRaw('s.id, s.approved_at, s.plan, MIN(o.id) AS first_order, COUNT(*) AS qty,
                SUM(COALESCE(o.agreed_cents, o.subtotal_cents - o.discount_cents) - CASE WHEN o.deposit_paid = 1 THEN o.deposit_cents ELSE 0 END) AS total, MAX(o.logestechs_order_id) AS waybill, MAX(o.dispatched_at) AS dispatched_at')
            ->orderByDesc('s.id')->get();

        try {
            $review = $pricing->review($group);
        } catch (ValidationException $exception) {
            return redirect()->route('workshop.discount-codes.edit', $group)->withErrors($exception->errors());
        }
        $orders = DB::table('workshop_orders')->where('discount_code_id', $code)->where('is_group', true)
            ->orderByRaw('shipment_id IS NOT NULL')->orderBy('id')
            ->get(['id', 'customer', 'subtotal_cents', 'discount_cents', 'agreed_cents', 'deposit_cents', 'deposit_paid', 'shipment_id', 'dispatched_at']);

        // Approvals are already archived with their original price, including pre-audit shipments.
        $events = DB::table('workshop_price_changes')->where('discount_code_id', $code)
            ->selectRaw('id, created_at, active_count, discount_cents, changes, NULL AS shipment_id')
            ->unionAll(DB::table('workshop_shipments')->where('discount_code_id', $code)
                ->selectRaw('id, approved_at, active_count, discount_cents, NULL AS changes, id AS shipment_id'))
            ->orderByDesc('created_at')->orderByDesc('shipment_id')->orderByDesc('id')->limit(30)->get();
        $codeDetails = $this->discounts->forWorkshopCode($group, $review['count']);

        return view('inventory_sashes.workshop.group', compact('group', 'shipments', 'codeDetails', 'orders', 'events') + $review);
    }

    public function approve(int $code, Request $request, WorkshopPricing $pricing)
    {
        $request->validate(['revision' => 'required|string|size:64']);
        $pricing->approve($code, $request->revision, $request->user()->id);

        return redirect()->route('workshop.group', $code)->with('success', 'تم تثبيت الأسعار. أرسل الدفعة ببوليصة واحدة بعد تجميع كل القطع.');
    }
}
