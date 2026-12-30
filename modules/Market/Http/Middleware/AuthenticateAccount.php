<?php

namespace Modules\Market\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Market\Models\Account;
use Modules\Market\Models\AccountToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs an app customer in from their token. Kept apart from the staff's Sanctum guard on purpose:
 * a customer's token must never pass for a user on the back office's API. "optional" lets guests browse.
 */
class AuthenticateAccount
{
    public function handle(Request $request, Closure $next, string $mode = 'required'): Response
    {
        $plain = (string) $request->bearerToken();
        $token = $plain === '' ? null : AccountToken::with('account')->where('token', hash('sha256', $plain))->first();
        $account = $token?->account;
        if ($account && ! $account->is_blocked) {
            if (! $token->last_used_at || $token->last_used_at->lt(now()->subHour())) {
                $token->update(['last_used_at' => now()]);
            }
            $request->attributes->set('market_account', $account);
            $request->attributes->set('market_token', $token);
        } elseif ($mode !== 'optional') {
            abort(401, __('Sign in to continue.'));
        }

        return $next($request);
    }

    public static function account(Request $request): ?Account
    {
        return $request->attributes->get('market_account');
    }
}
