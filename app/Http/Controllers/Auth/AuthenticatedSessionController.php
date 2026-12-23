<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\WorkshopAccess;
use App\Http\Middleware\WorkshopImpersonation;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(): View
    {
        return view('auth.login');
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $request->session()->forget(WorkshopImpersonation::SESSION_KEY);
        $request->session()->regenerate();

        // Redirect based on the user's role
        if ($request->user()->role === \App\Models\User::ROLE_WORKSHOP) {
            if (! \Illuminate\Support\Facades\DB::table('workshop_staff')->where('user_id', $request->user()->id)->where('active', true)->exists()) {
                $this->destroy($request);
                return redirect()->route('auth.login')->withErrors(['email' => 'حساب المشغل غير مفعّل. تواصل مع الإدارة.']);
            }

            return redirect()->route(WorkshopAccess::home($request->user()->id));
        }
        if ($request->user()?->isAdmin()) {
            $intended = $request->session()->get('url.intended');
            $rootUrls = [rtrim(url('/'), '/'), rtrim(route('admin.dashboard'), '/')];
            if ($intended && in_array(rtrim($intended, '/'), $rootUrls, true)) {
                $request->session()->forget('url.intended');
            }

            return redirect()->intended(route('workspace.select'));
        }

        return redirect()->intended(route('admin.dashboard'));
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect()->route('auth.login');
    }
}
