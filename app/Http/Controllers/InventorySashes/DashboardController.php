<?php

namespace App\Http\Controllers\InventorySashes;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\InventorySashes\WorkshopOrders;
use App\Services\InventorySashes\WorkshopStock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(WorkshopOrders $orders, WorkshopStock $stock): View
    {
        $storefrontVisible = Setting::sashStorefrontVisible();
        if (! Schema::hasTable('workshop_units')) {
            return view('inventory_sashes.dashboard', ['counts' => null, 'storefrontVisible' => $storefrontVisible]);
        }

        $open = $orders->withProgress(DB::table('workshop_orders as o')->whereNull('o.dispatched_at')
            ->select('o.id', 'o.customer', 'o.status'));
        $recent = (clone $open)->orderByDesc('id')->limit(5)->get();
        $counts = [
            'unassigned' => DB::table('workshop_units')->where('self_service', false)->whereNotNull('stage_id')->whereNull('worker_id')
                ->whereNull('report_id')->whereNull('help_id')->count(),
            'approvals' => DB::table('workshop_reports')->where('status', 'pending')->count(),
            'help' => DB::table('workshop_help')->whereNull('answered_at')->count(),
            'dispatch' => $open->where('progress', 'dispatch')->count(),
            'missing' => collect($stock->needs())->sum('shortage'),
        ];

        return view('inventory_sashes.dashboard', compact('counts', 'recent', 'storefrontVisible'));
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
