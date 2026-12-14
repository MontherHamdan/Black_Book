<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetInventorySashesLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $preference = $request->query('lang');

        if ($request->isMethod('GET') && in_array($preference, ['ar', 'en'], true)) {
            $request->session()->put('inventory_sashes_locale', $preference);

            return redirect()->to($request->fullUrlWithoutQuery('lang'));
        }

        $previousLocale = app()->getLocale();
        app()->setLocale($request->session()->get('inventory_sashes_locale', 'ar'));

        try {
            return $next($request);
        } finally {
            app()->setLocale($previousLocale);
        }
    }
}
