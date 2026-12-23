<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class WorkshopImpersonation
{
    public const SESSION_KEY = 'workshop_impersonation';

    public static function employees(): Builder
    {
        return User::query()->join('workshop_staff', 'workshop_staff.user_id', '=', 'users.id')
            ->where('workshop_staff.active', true)
            ->where('users.role', '!=', User::ROLE_ADMIN)->where('users.is_admin', false)
            ->select('users.*');
    }

    public static function change(Request $request, ?int $employeeId): void
    {
        $session = $request->session();
        $previous = $session->pull(self::SESSION_KEY);
        $adminId = $request->user()?->id;
        if ($employeeId !== null) {
            $session->put(self::SESSION_KEY, ['admin_id' => $adminId, 'employee_id' => $employeeId]);
        }

        // Invalidate forms from the previous identity, including other open tabs.
        $session->forget(['_old_input', 'errors', 'url.intended', 'bags', 'locations', 'success', 'error']);
        $session->regenerate(true);
        Log::info('workshop.employee_switch', [
            'admin_id' => $adminId, 'from_employee_id' => $previous['employee_id'] ?? null,
            'employee_id' => $employeeId, 'route' => $request->route()->getName(),
        ]);
    }

    public function handle(Request $request, Closure $next): Response
    {
        $identity = $request->session()->get(self::SESSION_KEY);
        if (! $identity || $request->routeIs('auth.login', 'auth.store', 'auth.logout')) {
            return $next($request);
        }

        $guard = Auth::guard('web');
        $admin = $guard->user();
        if (! $admin?->isAdmin() || $admin->id !== $identity['admin_id']) {
            self::change($request, null);

            return redirect()->route('auth.login');
        }

        // Only these strict-admin routes run as the original account during a switch.
        if ($request->routeIs('workshop.switch.*')) {
            return $next($request);
        }

        $employee = self::employees()->find($identity['employee_id']);
        if (! $employee) {
            self::change($request, null);

            return redirect()->route('inventory-sashes.dashboard')->with('warning', 'انتهى الدخول لأن حساب الموظف لم يعد متاحًا.');
        }

        if ($request->routeIs('admin.dashboard', 'inventory-sashes.dashboard', 'workspace.select')) {
            return redirect()->route(WorkshopAccess::home($employee->id));
        }
        abort_unless($request->routeIs('workshop.*'), 403);

        // Use the employee only for this request. Never sign in with their credentials
        // or change their remember token, and never keep the admin's permissions.
        $guard->setUser($employee);
        $request->attributes->set('workshopImpersonating', true);
        try {
            $response = $next($request);
            $response->headers->set('Cache-Control', 'private, no-store');

            return $response;
        } finally {
            $guard->setUser($admin);
            if (! $request->isMethodSafe()) {
                Log::info('workshop.employee_request', $identity + [
                    'route' => $request->route()->getName(), 'method' => $request->method(),
                    'status' => isset($response) ? $response->getStatusCode() : null,
                ]);
            }
        }
    }
}
