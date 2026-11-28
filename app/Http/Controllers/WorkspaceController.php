<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

class WorkspaceController extends Controller
{
    /**
     * Display the standalone admin workspace selection portal.
     */
    public function index(): View
    {
        return view('workspace.select');
    }
}
