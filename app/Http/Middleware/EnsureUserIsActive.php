<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() && ! $request->user()->is_active) {
            if (! $request->hasSession()) {
                $token = $request->user()->currentAccessToken();
                if ($token instanceof PersonalAccessToken) {
                    $token->delete();
                }
                abort(403, __('This account is disabled.'));
            }
            Auth::guard('web')->logout();
            $request->session()->invalidate();

            return redirect()->route('login')->withErrors(['email' => __('This account is disabled.')]);
        }

        return $next($request);
    }
}
