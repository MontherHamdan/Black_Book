<?php

namespace App\Http\Controllers\InventorySashes;

use App\Http\Controllers\Controller;
use App\Http\Middleware\WorkshopAccess;
use App\Http\Middleware\WorkshopImpersonation;
use App\Services\InventorySashes\WorkshopPay;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WorkshopSessionController extends Controller
{
    public function index(): JsonResponse
    {
        $employees = WorkshopImpersonation::employees()
            ->select(['users.id', 'users.name', 'users.email', ...array_keys(WorkshopPay::ROLES)])
            ->orderBy('users.name')->get();
        $stages = DB::table('stage_users as su')->join('production_stages as s', 's.id', '=', 'su.stage_id')
            ->whereIn('su.user_id', $employees->modelKeys())->where('s.is_active', true)
            ->orderBy('s.name_ar')->get(['su.user_id', 's.name_ar'])->groupBy('user_id');

        return response()->json($employees->map(function ($employee) use ($stages) {
            $roles = array_filter(WorkshopPay::ROLES, fn ($role) => $employee->$role, ARRAY_FILTER_USE_KEY);
            $names = $stages->get($employee->id, collect())->pluck('name_ar')->merge(array_values($roles));

            return $employee->only('id', 'name', 'email') + ['departments' => $names->implode(' · ')];
        }))->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['employee_id' => 'required|integer|min:1']);
        $employee = WorkshopImpersonation::employees()->findOrFail($data['employee_id']);
        WorkshopImpersonation::change($request, $employee->id);

        return redirect()->route(WorkshopAccess::home($employee->id));
    }

    public function destroy(Request $request): RedirectResponse
    {
        abort_unless($request->session()->has(WorkshopImpersonation::SESSION_KEY), 403);
        WorkshopImpersonation::change($request, null);

        return redirect()->route('inventory-sashes.dashboard');
    }
}
