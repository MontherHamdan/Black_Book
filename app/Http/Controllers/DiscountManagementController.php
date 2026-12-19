<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

abstract class DiscountManagementController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            abort_unless($request->user()?->isAdmin() || $request->user()?->isSupervisor(), 403);
            return $next($request);
        });
    }

    protected function managementView(string $template, array $data = []): View
    {
        return view('admin.'.$template, $data + ['discountPrefix' => request()->routeIs('workshop.*') ? 'workshop.' : '']);
    }

    protected function returnToList(string $resource, string $message): RedirectResponse
    {
        $prefix = request()->routeIs('workshop.*') ? 'workshop.' : '';

        return redirect()->route($prefix.$resource.'.index')->with('success', $message);
    }
}
