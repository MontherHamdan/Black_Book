<?php

namespace App\Http\Controllers\InventorySashes;

use App\Http\Controllers\Controller;
use App\Services\InventorySashes\WorkshopOrders;
use App\Services\InventorySashes\WorkshopStock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(WorkshopOrders $orders, WorkshopStock $stock): View
    {
        if (! Schema::hasTable('workshop_units')) {
            return view('inventory_sashes.dashboard', ['counts' => null]);
        }

        $open = $orders->withProgress(DB::table('workshop_orders as o')->whereNull('o.dispatched_at')
            ->select('o.id', 'o.customer', 'o.status'));
        $recent = (clone $open)->orderByDesc('id')->limit(5)->get();
        $counts = [
            'unassigned' => DB::table('workshop_units')->whereNotNull('stage_id')->whereNull('worker_id')
                ->whereNull('report_id')->whereNull('help_id')->count(),
            'approvals' => DB::table('workshop_reports')->where('status', 'pending')->count(),
            'help' => DB::table('workshop_help')->whereNull('answered_at')->count(),
            'dispatch' => $open->where('progress', 'dispatch')->count(),
            'missing' => collect($stock->needs())->sum('missing'),
        ];

        return view('inventory_sashes.dashboard', compact('counts', 'recent'));
    }
}
