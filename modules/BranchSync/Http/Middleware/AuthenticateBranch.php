<?php

namespace Modules\BranchSync\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\BranchSync\Services\BranchTokens;
use Symfony\Component\HttpFoundation\Response;

/** Head office endpoints: the caller is a branch server with its token, not a user. */
class AuthenticateBranch
{
    public function __construct(private BranchTokens $tokens) {}

    public function handle(Request $request, Closure $next): Response
    {
        $branch = $this->tokens->resolve($request->bearerToken());
        if (! $branch) {
            return response()->json(['message' => 'Unknown branch or wrong token.'], 401);
        }
        $branch->forceFill(['last_seen_at' => now()])->save();
        $request->attributes->set('branch', $branch);

        return $next($request);
    }
}
