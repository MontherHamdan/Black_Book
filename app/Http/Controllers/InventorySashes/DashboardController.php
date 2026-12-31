<?php

namespace App\Http\Controllers\InventorySashes;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Setting;
use App\Services\InventorySashes\DashboardPeriod;
use App\Services\InventorySashes\DashboardProduction;
use App\Services\InventorySashes\DashboardSales;
use App\Services\InventorySashes\DashboardScope;
use App\Services\InventorySashes\WorkshopInventory;
use App\Services\InventorySashes\WorkshopOrders;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request, WorkshopOrders $orders, WorkshopInventory $inventory): View|JsonResponse
    {
        $storefrontVisible = Setting::sashStorefrontVisible();
        if (! Schema::hasTable('workshop_units')) {
            return view('inventory_sashes.dashboard', ['counts' => null, 'storefrontVisible' => $storefrontVisible]);
        }

        $period = DashboardPeriod::fromRequest($request);
        $now = CarbonImmutable::now();
        $scope = new DashboardScope;
        $sales = new DashboardSales($scope);
        $open = $orders->withProgress($scope->demand(DB::table('workshop_orders as o'))
            ->whereNull('o.dispatched_at')->select('o.id', 'o.customer', 'o.status', 'o.created_at'));
        $cutoff = $now->subHours(48);
        if ($request->filled('detail')) {
            return $this->details($request, $period, $sales, $scope, $open, $cutoff);
        }

        // Calculate both the status counts and the 48-hour alert in one pass over the progress query.
        $summary = (clone $open)->selectRaw('CASE WHEN status = ? THEN ? ELSE progress END AS step, COUNT(*) AS qty,
            SUM(CASE WHEN status <> ? AND created_at <= ? THEN 1 ELSE 0 END) AS overdue',
            [Order::STATUS_POSTPONED, 'postponed', Order::STATUS_POSTPONED, $cutoff])->groupBy('step')->get();
        $states = $summary->pluck('qty', 'step');
        $recent = (clone $open)->orderByDesc('id')->limit(5)->get();
        $production = (new DashboardProduction($scope))->summary($period, $now);
        $stock = $inventory->inventory($scope);
        $counts = [
            'unassigned' => $production['unassigned'],
            'approvals' => $production['approvals'],
            'help' => $production['help'],
            'dispatch' => (int) $states->get('dispatch', 0),
            'missing' => $stock->sum('missing'),
        ];
        $data = compact('counts', 'recent', 'states', 'period', 'now', 'production', 'stock') + [
            'sales' => $sales->summary($period),
            'late' => $summary->sum('overdue'),
        ];

        if ($request->expectsJson()) {
            return response()->json(['html' => view('inventory_sashes.dashboard.metrics', $data)->render(),
                'recent' => view('inventory_sashes.dashboard.recent', $data)->render(),
                'updated' => $now->format('H:i'), 'date' => $now->toDateString()])
                ->header('Cache-Control', 'private, no-store');
        }

        return view('inventory_sashes.dashboard', $data + compact('storefrontVisible'));
    }

    private function details(Request $request, DashboardPeriod $period, DashboardSales $sales,
        DashboardScope $scope, Builder $open, CarbonImmutable $cutoff): View
    {
        $detail = $request->query('detail');
        $query = match ($detail) {
            'orders', 'value', 'paid', 'balance', 'pieces', 'unpriced' => $sales->orders($period->start, $period->end)
                ->when($detail === 'paid', fn ($q) => $q->where('o.deposit_paid', true))
                ->when($detail === 'unpriced', fn ($q) => $q->whereNull('o.agreed_cents')->whereNull('o.subtotal_cents'))
                ->when(in_array($detail, ['value', 'balance']), fn ($q) => $q->where(fn ($p) => $p->whereNotNull('o.agreed_cents')->orWhereNotNull('o.subtotal_cents'))),
            'sent' => $scope->orders()->where('o.dispatched_at', '>=', $period->start)->where('o.dispatched_at', '<', $period->end),
            'late' => $open->where('status', '!=', Order::STATUS_POSTPONED)->where('created_at', '<=', $cutoff),
            'postponed' => $open->where('status', Order::STATUS_POSTPONED),
            'preparing', 'dispatch', 'collect', 'group' => $open->where('progress', $detail)->where('status', '!=', Order::STATUS_POSTPONED),
            default => abort(404),
        };
        if (in_array($detail, ['late', 'postponed', 'preparing', 'dispatch', 'collect', 'group'])) {
            $query = DB::table('workshop_orders as o')->whereIn('o.id', $query->select('id'));
        }
        $items = $query->select('o.*')->selectSub(DB::table('workshop_lines')->whereColumn('order_id', 'o.id')
            ->selectRaw('SUM(quantity)'), 'quantity')->when($detail === 'late', fn ($q) => $q->orderBy('o.created_at'))
            ->orderByDesc('o.id')
            ->paginate(25)->withQueryString();

        return view('inventory_sashes.dashboard.details', compact('period', 'detail', 'items'));
    }

    public function updateStorefront(Request $request): RedirectResponse
    {
        $request->validate(['visible' => ['required', 'boolean']]);
        $visible = $request->boolean('visible');
        Setting::updateOrCreate(['key' => Setting::SASH_STOREFRONT], ['value' => $visible ? '1' : '0']);

        return redirect()->route('inventory-sashes.dashboard')
            ->with('success', __($visible ? 'inventory_sashes.storefront_enabled' : 'inventory_sashes.storefront_disabled'));
    }
}
