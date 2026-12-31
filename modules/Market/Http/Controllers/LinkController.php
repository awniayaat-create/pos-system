<?php

namespace Modules\Market\Http\Controllers;

use App\Core\Audit\Audit;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Modules\Channels\Support\ChannelOrderRejected;
use Modules\Market\Actions\ReceiveMenu;
use Modules\Market\Actions\SubmitChange;
use Modules\Market\Models\Change;
use Modules\Market\Models\LinkItem;
use Modules\Market\Models\StoreLink;
use Modules\Market\Services\LinkedOrders;
use Modules\Market\Services\StoreLinks;

/** What a store's own Nuqta calls (/api/v1/market-link/*), with its link code's key. */
class LinkController extends Controller
{
    private function link(Request $request): StoreLink
    {
        return $request->attributes->get('link');
    }

    /** Whose store it is, and how its menu stands. */
    public function hello(Request $request, StoreLinks $links): JsonResponse
    {
        $data = $request->validate(['installation' => ['required', 'string', 'max:64'], 'currency' => ['required', 'string', 'max:8']]);
        abort_if($data['currency'] !== config('pos.currency'), 422, __('This Nuqta uses another currency than the app.'));
        $links->claim($link = $this->link($request), $data['installation']);
        $store = $link->store;
        $open = Change::open()->where('store_id', $store->id)->where('kind', 'item')->latest('id')->get();

        return response()->json([
            'store' => ['name' => $store->name, 'active' => $store->is_active, 'open' => $store->isOpen(), 'commission' => (float) $store->commission],
            'items' => LinkItem::where('store_id', $store->id)->whereNotNull('product_id')->count(),
            'waiting' => $open->where('state', 'pending')->count(),
            'rejected' => $open->where('state', 'rejected')->take(20)->map(fn (Change $c) => ['name' => $c->data['name'], 'reason' => $c->reason])->values(),
            'most_items' => SubmitChange::MOST_ITEMS,
        ]);
    }

    public function menu(Request $request, ReceiveMenu $receive): JsonResponse
    {
        $data = $request->validate([
            'items' => ['present', 'array', 'max:200'],
            'items.*.ref' => ['required', 'string', 'max:40', 'distinct'],
            'items.*.name' => ['required', 'string', 'max:80'],
            'items.*.price' => ['required', 'integer', 'between:1,100000000'],
            'items.*.section' => ['present', 'nullable', 'string', 'max:40'],
            'items.*.available' => ['required', 'boolean'],
            'items.*.photo' => ['nullable', 'string', 'max:64'],
            'items.*.sizes' => ['present', 'array', 'max:12'],
            'items.*.sizes.*.ref' => ['required', 'string', 'max:40'],
            'items.*.sizes.*.name' => ['required', 'string', 'max:40'],
            'items.*.sizes.*.price' => ['required', 'integer', 'between:1,100000000'],
            'items.*.sizes.*.available' => ['required', 'boolean'],
            // An empty list would wipe the menu: never what a store means.
            'refs' => ['nullable', 'array', 'min:1', 'max:'.SubmitChange::MOST_ITEMS],
            'refs.*' => ['string', 'max:40'],
        ]);
        $link = $this->link($request);
        $items = array_map(fn ($i) => [
            'ref' => $i['ref'], 'name' => trim($i['name']), 'price' => (int) $i['price'], 'section' => trim((string) $i['section']), 'available' => (bool) $i['available'], 'photo' => $i['photo'] ?? null,
            'sizes' => array_map(fn ($s) => ['ref' => $s['ref'], 'name' => trim($s['name']), 'price' => (int) $s['price'], 'available' => (bool) $s['available']], array_values($i['sizes'])),
        ], $data['items']);

        $photos = Cache::lock('market.link.'.$link->store_id, 120)->block(30, fn () => $receive($link, $items, $data['refs'] ?? null));

        return response()->json(['photos' => $photos]);
    }

    public function photo(Request $request, ReceiveMenu $receive): JsonResponse
    {
        $data = $request->validate(['ref' => ['required', 'string', 'max:40'], 'photo' => ['required', 'file', 'max:8192']]);
        $link = $this->link($request);
        Cache::lock('market.link.'.$link->store_id, 120)->block(30, fn () => $receive->photo($link, $data['ref'], $request->file('photo')));

        return response()->json(['ok' => true]);
    }

    /** Its open orders, and how the ones it still works on stand. "paused_until" comes only when the till changed it. */
    public function orders(Request $request, LinkedOrders $orders, ReceiveMenu $menu): JsonResponse
    {
        $data = $request->validate(['following' => ['nullable', 'array', 'max:300'], 'following.*' => ['uuid'], 'paused_until' => ['sometimes', 'nullable', 'date']]);
        $store = $this->link($request)->store;
        if (array_key_exists('paused_until', $data)) {
            $until = $data['paused_until'] ? CarbonImmutable::parse($data['paused_until'])->min(now()->addDay()) : null;
            $store->update(['paused_until' => $until]);
            Audit::log($until?->isFuture() ? 'market_store.paused' : 'market_store.resumed', $store, ['by' => 'link']);
        }
        $menu->settle($store);

        return response()->json(['orders' => $orders->for($store, $data['following'] ?? [])]);
    }

    public function move(Request $request, string $uuid, LinkedOrders $orders): JsonResponse
    {
        $data = $request->validate(['state' => ['required', Rule::in(['accepted', 'ready', 'delivered', 'cancelled'])], 'reason' => ['nullable', 'string', 'max:200']]);
        $link = $this->link($request);
        try {
            $state = $orders->move($link->store, $uuid, $data['state'], $data['reason'] ?? null);
        } catch (ChannelOrderRejected $e) {
            return response()->json(['reason' => $e->reason, 'message' => $e->getMessage()], $e->status);
        }

        return response()->json(['state' => $state]);
    }
}
