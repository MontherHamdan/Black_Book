<?php

namespace App\Http\Middleware;

use App\Services\CustomerAccountService;
use Closure;
use Illuminate\Http\Request;

class EnsureCustomer
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless(app(CustomerAccountService::class)->current(), 401, 'يرجى تسجيل الدخول.');

        return $next($request);
    }
}
