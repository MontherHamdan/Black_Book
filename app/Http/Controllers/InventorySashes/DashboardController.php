<?php

namespace App\Http\Controllers\InventorySashes;

use App\Http\Controllers\Controller;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /**
     * Display the main dashboard for the Inventory & Sashes workspace.
     */
    public function index(): View
    {
        return view('inventory_sashes.dashboard');
    }
}
