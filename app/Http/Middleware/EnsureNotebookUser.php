<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;

class EnsureNotebookUser
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->user()->role === User::ROLE_WORKSHOP) {
            if ($request->routeIs('admin.dashboard')) {
                return redirect()->route('workshop.index');
            }
            abort(403);
        }

        return $next($request);
    }
}
