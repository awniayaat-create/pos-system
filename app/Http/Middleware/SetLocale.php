<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->user()?->locale
            ?? ($request->hasSession() ? $request->session()->get('locale') : null)
            ?? Setting::get('locale.default', config('app.locale'));

        if (array_key_exists($locale, config('pos.locales'))) {
            app()->setLocale($locale);
        }

        return $next($request);
    }
}
