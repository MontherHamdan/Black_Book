<?php

namespace App\Http\Controllers\InventorySashes;

use App\Http\Controllers\Controller;
use App\Models\DiscountCode;
use App\Models\Plan;
use App\Services\InventorySashes\WorkshopPricing;
use App\Services\OrderDiscountDetails;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WorkshopGroupController extends Controller
{
    public function __construct(private OrderDiscountDetails $discounts) {}

    public function index()
    {
        $counts = DB::table('workshop_orders')->where('is_group', true)->groupBy('discount_code_id')
            ->selectRaw('discount_code_id, COUNT(*) AS orders_count, COUNT(*) - COUNT(shipment_id) AS pending_count');
        $codes = DiscountCode::where('is_group', true)->with('plan')
            ->leftJoinSub($counts, 'counts', 'counts.discount_code_id', 'discount_codes.id')
            ->select('discount_codes.*', 'counts.orders_count', 'counts.pending_count')
            ->orderByDesc('pending_count')->orderByDesc('discount_codes.id')->paginate(25);
        $individual = DiscountCode::where('is_group', false)->orderByDesc('id')->paginate(15, ['*'], 'individual');
        $usage = DB::table('workshop_orders')->whereIn('discount_code_id', $individual->pluck('id'))
            ->groupBy('discount_code_id')->selectRaw('discount_code_id, COUNT(*) AS usage_count')->pluck('usage_count', 'discount_code_id');
        $ladder = Plan::ladder();

        $details = [];
        foreach ($codes as $code) {
            $details[$code->id] = $this->discounts->forWorkshopCode($code, (int) $code->orders_count, $ladder);
        }
        foreach ($individual as $code) {
            $details[$code->id] = $this->discounts->forWorkshopCode($code, (int) $usage->get($code->id, 0));
        }

        return view('inventory_sashes.workshop.groups', compact('codes', 'ladder', 'individual', 'usage', 'details'));
    }

    public function show(int $code, WorkshopPricing $pricing)
    {
        $group = DiscountCode::where('is_group', true)->findOrFail($code);
        $shipments = DB::table('workshop_shipments as s')->join('workshop_orders as o', 'o.shipment_id', 's.id')
            ->where('s.discount_code_id', $code)->groupBy('s.id', 's.approved_at', 's.plan')
            ->selectRaw('s.id, s.approved_at, s.plan, MIN(o.id) AS first_order, COUNT(*) AS qty,
                SUM(o.subtotal_cents - o.discount_cents) AS total, MAX(o.logestechs_order_id) AS waybill, MAX(o.dispatched_at) AS dispatched_at')
            ->orderByDesc('s.id')->get();

        $review = $pricing->review($group);
        $codeDetails = $this->discounts->forWorkshopCode($group, $review['count']);

        return view('inventory_sashes.workshop.group', compact('group', 'shipments', 'codeDetails') + $review);
    }

    public function approve(int $code, Request $request, WorkshopPricing $pricing)
    {
        $request->validate(['revision' => 'required|string|size:64']);
        $pricing->approve($code, $request->revision, $request->user()->id);

        return redirect()->route('workshop.group', $code)->with('success', 'تم تثبيت الأسعار. أرسل الدفعة ببوليصة واحدة بعد تجميع كل القطع.');
    }
}
