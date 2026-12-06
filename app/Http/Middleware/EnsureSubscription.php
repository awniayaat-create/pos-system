<?php

namespace App\Http\Middleware;

use App\Core\Subscription\Subscription;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * When the subscription has run out (past the grace days), selling stops and every page leads
 * to the renewal page. Sales the tills already made still sync, sessions can still be closed,
 * and people can still log in and out. Does nothing while subscriptions are off.
 */
class EnsureSubscription
{
    private const ALWAYS = [
        'subscription', 'subscription/*', 'login', 'logout', 'locale', 'activate', 'up', 'build/*', 'favicon.*', 'brand.json',
        'pos-sw.js', 'manifest.webmanifest', 'r/*', 'signup', 'signup/*',
        'pos/orders/sync', 'api/v1/pos/orders/sync', 'pos/heartbeat', 'api/v1/pos/heartbeat', 'api/v1/auth/token',
        'pos/sessions/*/close', 'api/v1/pos/sessions/*/close', 'api/v1/hq/*',
    ];

    public function __construct(private Subscription $subscription) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('subscription.enabled') || $request->is(...self::ALWAYS) || $this->subscription->canSell()) {
            return $next($request);
        }

        $message = __('The subscription has ended. Renew it to keep selling.');
        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json(['message' => $message, 'subscription' => 'expired'], 402);
        }

        return redirect()->route('subscription')->with('error', $message);
    }
}
