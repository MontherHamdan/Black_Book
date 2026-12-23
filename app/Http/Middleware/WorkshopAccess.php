<?php

namespace App\Http\Middleware;

use App\Services\InventorySashes\WorkshopPay;
use App\Services\InventorySashes\WorkshopStock;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WorkshopAccess
{
    public static function home(int $userId): string
    {
        return config('workshop.self_service', true) && DB::table('stage_users')->where('user_id', $userId)->exists()
            ? 'workshop.bags'
            : 'workshop.index';
    }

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
        $stages = DB::table('stage_users as m')->join('production_stages as s', 's.id', 'm.stage_id')
            ->where('m.user_id', $user->id)->where('s.is_active', true)->get(['s.id', 's.code', 's.name_ar']);
        $request->attributes->set('workshopStages', $stages);
        $request->attributes->set('workshopBags', $permissions['supervise'] || $stages->isNotEmpty());
        $request->attributes->set('workshopCutOnly', ! $permissions['supervise'] && $stages->isNotEmpty()
            && $stages->every(fn ($stage) => WorkshopStock::isCut($stage)));

        $previous = app()->getLocale();
        app()->setLocale('ar');
        try {
            return $next($request);
        } finally {
            app()->setLocale($previous);
        }
    }
}
