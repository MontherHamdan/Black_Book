<?php

namespace App\Http\Middleware;

use App\Services\InventorySashes\WorkshopPay;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WorkshopAccess
{
    public function handle(Request $request, Closure $next, string ...$roles)
    {
        $user = $request->user();
        $staff = DB::table('workshop_staff')->where('user_id', $user->id)->where('active', true)->first();
        abort_unless($user->isAdmin() || $staff, 403);
        $permissions = ['admin' => $user->isAdmin()];
        foreach (WorkshopPay::ROLES as $key => $_) {
            $permissions[$key] = $user->isAdmin() || $staff->$key;
        }
        abort_if($roles && ! array_intersect($roles, array_keys(array_filter($permissions))), 403);
        $request->attributes->set('workshop', $permissions);

        $previous = app()->getLocale();
        app()->setLocale('ar');
        try {
            return $next($request);
        } finally {
            app()->setLocale($previous);
        }
    }
}
