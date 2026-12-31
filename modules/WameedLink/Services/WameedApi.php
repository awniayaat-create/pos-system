<?php

namespace Modules\WameedLink\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Modules\WameedLink\Support\Link;
use RuntimeException;

/** Calls to Wameed with this shop's key. */
class WameedApi
{
    public function http(?Link $link = null, int $timeout = 20): PendingRequest
    {
        $link ??= Link::current() ?? throw new RuntimeException('Not linked to Wameed.');

        // Never on to another address: the key would go with it.
        return Http::baseUrl($link->url.'/api/v1/market-link')->withToken($link->token)->acceptJson()->connectTimeout(6)->timeout($timeout)->withoutRedirecting();
    }
}
