<?php

namespace Modules\Market\Http\Middleware;

use App\Models\Setting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The whole app can be switched off (maintenance), and it speaks the shop's language. */
class MarketOpen
{
    public function handle(Request $request, Closure $next): Response
    {
        app()->setLocale((string) Setting::get('locale.default', config('app.locale')));
        abort_unless((bool) Setting::get('market.enabled', true), 503, __('The app is closed for a short while: try again later.'));

        return $next($request);
    }
}
