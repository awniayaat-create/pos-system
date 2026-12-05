<?php

namespace Modules\Channels\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Channels\Models\Channel;
use Modules\Channels\Models\ChannelOrder;
use Modules\Channels\Services\ChannelOrderBook;
use Modules\Channels\Support\ChannelOrderRejected;

/**
 * What a delivery app (or an aggregator hub) calls, with the channel's key as a
 * bearer token: read the menu with prices and sold out items, send orders,
 * cancel them, and ask where they are. See docs/adr/0008-order-channels.md.
 */
class ChannelApiController extends Controller
{
    public function __construct(private ChannelOrderBook $book) {}

    public function menu(Request $request, string $code, ProductCatalog $catalog): JsonResponse
    {
        $channel = $this->channel($request, $code);
        $menu = $catalog->posCatalog();

        return response()->json([
            'categories' => array_map(fn ($c) => ['id' => $c['id'], 'parent_id' => $c['parent_id'], 'name' => $c['name']], $menu['categories']),
            'products' => array_map(fn ($p) => [
                'id' => $p['id'], 'sku' => $p['sku'], 'name' => $p['name'], 'name_alt' => $p['name_alt'], 'category_id' => $p['category_id'],
                'price' => $p['price'], 'image' => $p['image'], 'available' => $p['available'] ?? true,
            ], $menu['products']),
            'currency' => config('pos.currency'),
            'accepting' => ! $channel->isPaused(),
            'paused_until' => $channel->isPaused() ? $channel->paused_until->toIso8601String() : null,
            'version' => $menu['version'],
        ]);
    }

    public function store(Request $request, string $code): JsonResponse
    {
        $this->channel($request, $code);
        $data = $request->validate([
            'external_id' => ['required', 'string', 'max:80'],
            'customer.name' => ['nullable', 'string', 'max:120'],
            'customer.phone' => ['nullable', 'string', 'max:40'],
            'customer.address' => ['nullable', 'string', 'max:500'],
            'customer.lat' => ['nullable', 'numeric', 'between:-90,90'],
            'customer.lng' => ['nullable', 'numeric', 'between:-180,180'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.product_id' => ['nullable', 'integer', 'required_without:lines.*.sku'],
            'lines.*.sku' => ['nullable', 'string', 'max:64'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:1000'],
            'lines.*.note' => ['nullable', 'string', 'max:255'],
            'paid' => ['nullable', 'boolean'],
            'note' => ['nullable', 'string', 'max:500'],
            'due_at' => ['nullable', 'date'],
        ]);

        try {
            $order = $this->book->place($code, [
                'external_id' => $data['external_id'],
                'customer_name' => $data['customer']['name'] ?? null,
                'customer_phone' => $data['customer']['phone'] ?? null,
                'address' => $data['customer']['address'] ?? null,
                'lat' => $data['customer']['lat'] ?? null,
                'lng' => $data['customer']['lng'] ?? null,
                'lines' => $data['lines'],
                'prepaid' => $data['paid'] ?? true,
                'note' => $data['note'] ?? null,
                'due_at' => $data['due_at'] ?? null,
            ]);
        } catch (ChannelOrderRejected $e) {
            return response()->json(['reason' => $e->reason, 'message' => $e->getMessage()] + $e->details, $e->status);
        }

        return response()->json(['order' => $this->public($order->toArray())], 201);
    }

    public function show(Request $request, string $code, string $externalId): JsonResponse
    {
        $channel = $this->channel($request, $code);
        $order = ChannelOrder::where('channel_id', $channel->id)->where('external_id', $externalId)->firstOrFail();

        return response()->json(['order' => $this->public($order->toData()->toArray())]);
    }

    public function cancel(Request $request, string $code, string $externalId): JsonResponse
    {
        $channel = $this->channel($request, $code);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);
        $order = ChannelOrder::with('channel')->where('channel_id', $channel->id)->where('external_id', $externalId)->firstOrFail();
        try {
            $this->book->cancel($order, $data['reason'] ?? 'Cancelled by '.$channel->name);
        } catch (ChannelOrderRejected $e) {
            return response()->json(['reason' => $e->reason, 'message' => $e->getMessage()], $e->status);
        }

        return response()->json(['order' => $this->public($order->refresh()->toData()->toArray())]);
    }

    private function channel(Request $request, string $code): Channel
    {
        $channel = Channel::where('code', $code)->where('is_active', true)->first();
        $token = (string) $request->bearerToken();
        abort_unless($channel && $channel->token && $token !== '' && hash_equals($channel->token, $token), 401, 'Unknown channel or key.');

        return $channel;
    }

    private function public(array $order): array
    {
        return array_intersect_key($order, array_flip(['uuid', 'number', 'external_id', 'state', 'total', 'courier', 'placed_at', 'due_at']));
    }
}
