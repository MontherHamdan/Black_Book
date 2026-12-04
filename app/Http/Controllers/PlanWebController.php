<?php

namespace App\Http\Controllers;

use App\Models\DiscountCode;
use App\Models\Plan;
use App\Services\GroupPricing;
use App\Services\PlanRanges;
use Illuminate\Http\Request;

class PlanWebController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            abort_unless($request->user()?->isAdmin() || $request->user()?->isSupervisor(), 403);
            return $next($request);
        });
    }

    public function index()
    {
        // Ladder order first; plans still without a range last.
        $plans = Plan::orderByRaw('min_orders is null')->orderBy('min_orders')->orderByDesc('id')->get();
        return view('admin.plans.index', compact('plans'));
    }

    public function create()
    {
        return view('admin.plans.create');
    }

    public function store(Request $request, GroupPricing $pricing)
    {
        $fields = $this->fields($request);
        $pricing->changeLadder(fn () => Plan::create($this->withRange($fields, $request)));

        return redirect()->route('plans.index')->with('success', 'Plan created successfully.');
    }

    public function edit(Plan $plan)
    {
        return view('admin.plans.edit', compact('plan'));
    }

    public function update(Request $request, Plan $plan, GroupPricing $pricing)
    {
        $fields = $this->fields($request);
        $pricing->changeLadder(fn () => $plan->update($this->withRange($fields, $request, $plan)));

        return redirect()->route('plans.index')->with('success', 'Plan updated successfully.');
    }

    public function destroy(Plan $plan, GroupPricing $pricing)
    {
        abort_if(DiscountCode::where('plan_id', $plan->id)->exists(), 422, 'الخطة مستخدمة بأكواد خصم ولا يمكن حذفها.');
        $pricing->changeLadder(fn () => $plan->delete());

        return redirect()->route('plans.index')->with('success', 'Plan deleted successfully.');
    }

    private function fields(Request $request): array
    {
        $data = $request->validate([
            'title' => 'required|string|max:255', 'book_price' => 'required|numeric|min:0',
            'features' => 'nullable|array', 'features.*' => 'nullable|string|max:255',
        ]);
        $data['features'] = array_values(array_filter($data['features'] ?? []));

        return $data;
    }

    // Runs inside GroupPricing::changeLadder so the overlap check sees the locked, current ladder.
    private function withRange(array $fields, Request $request, ?Plan $plan = null): array
    {
        $range = PlanRanges::validate($request->only(['min_orders', 'max_orders', 'discount_price']), $plan?->id);

        return $fields + $range + [
            // Kept for older API consumers that read person_number.
            'person_number' => (string) $range['min_orders'],
            // The old list of ranges inside one plan is replaced by the plan's own range.
            'tiers' => null,
        ];
    }
}
