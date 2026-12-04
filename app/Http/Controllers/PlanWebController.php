<?php

namespace App\Http\Controllers;

use App\Models\Plan;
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
        $plans = Plan::orderByDesc('id')->get();
        return view('admin.plans.index', compact('plans'));
    }

    public function create()
    {
        return view('admin.plans.create');
    }

    public function store(Request $request)
    {
        Plan::create($this->validated($request));

        return redirect()->route('plans.index')->with('success', 'Plan created successfully.');
    }

    public function edit(Plan $plan)
    {
        return view('admin.plans.edit', compact('plan'));
    }

    public function update(Request $request, Plan $plan)
    {
        $data = $this->validated($request);
        \Illuminate\Support\Facades\DB::transaction(function () use ($plan, $data) {
            $codes = \App\Models\DiscountCode::where('plan_id', $plan->id)->orderBy('id')->lockForUpdate()->get();
            $plan->update($data);
            foreach ($codes as $code) app(\App\Services\GroupPricing::class)->reprice($code);
        }, 3);

        return redirect()->route('plans.index')->with('success', 'Plan updated successfully.');
    }

    public function destroy(Plan $plan)
    {
        abort_if(\App\Models\DiscountCode::where('plan_id', $plan->id)->exists(), 422, 'الخطة مستخدمة بأكواد خصم ولا يمكن حذفها.');
        $plan->delete();
        return redirect()->route('plans.index')->with('success', 'Plan deleted successfully.');
    }
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => 'required|string|max:255', 'book_price' => 'required|numeric|min:0',
            'features' => 'nullable|array', 'features.*' => 'nullable|string|max:255',
            'tiers' => 'required|array|min:1|max:50',
        ]);
        $data['tiers'] = \App\Services\PlanTiers::validate($data['tiers']);
        $data['features'] = array_values(array_filter($data['features'] ?? []));
        // Keep legacy API consumers compatible; tier-aware clients show the complete table.
        $data['discount_price'] = max(array_column($data['tiers'], 'discount'));
        $data['person_number'] = (string) $data['tiers'][0]['min_orders'];
        return $data;
    }
}
