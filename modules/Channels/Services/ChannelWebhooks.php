<?php

namespace Modules\Channels\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Modules\Channels\Models\Channel;
use Throwable;

/**
 * Tells delivery apps (or a middleware such as an aggregator hub) what changed:
 * an item sold out or back, and the states of their orders. Each body is signed
 * with the channel's key: X-Nuqta-Signature = hex HMAC-SHA256 of the raw body.
 */
class ChannelWebhooks
{
    public function send(Channel $channel, string $event, array $data): bool
    {
        if (! $channel->is_active || ! $channel->webhook_url || ! $channel->token) {
            return false;
        }
        $body = json_encode(['event' => $event, 'channel' => $channel->code, 'data' => $data, 'at' => now()->toIso8601String()], JSON_UNESCAPED_UNICODE);
        try {
            return Http::timeout(8)->withHeaders([
                'X-Nuqta-Event' => $event,
                'X-Nuqta-Signature' => hash_hmac('sha256', $body, $channel->token),
            ])->withBody($body, 'application/json')->post($channel->webhook_url)->successful();
        } catch (Throwable $e) {
            Log::warning('Channel webhook failed', ['channel' => $channel->code, 'event' => $event, 'error' => $e->getMessage()]);

            return false;
        }
    }

    /** Every app with a webhook hears about a sold out item at once. */
    public function broadcast(string $event, array $data): void
    {
        Channel::where('is_active', true)->whereNotNull('webhook_url')->get()->each(fn (Channel $c) => $this->send($c, $event, $data));
    }
}
