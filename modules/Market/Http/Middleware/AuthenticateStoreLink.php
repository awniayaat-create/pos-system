<?php

namespace Modules\Market\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Market\Services\StoreLinks;
use Symfony\Component\HttpFoundation\Response;

/** The caller is a store's own Nuqta with its key, not a person. */
class AuthenticateStoreLink
{
    public function __construct(private StoreLinks $links) {}

    public function handle(Request $request, Closure $next): Response
    {
        $link = $this->links->resolve($request->bearerToken());
        if (! $link) {
            return response()->json(['message' => __('This link code no longer works: ask for a new one.')], 401);
        }
        $link->forceFill(['seen_at' => now()])->save();
        $request->attributes->set('link', $link);

        return $next($request);
    }
}
