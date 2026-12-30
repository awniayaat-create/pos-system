<?php

namespace Modules\Market\Http\Controllers;

use App\Core\Audit\Audit;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Channels\Contracts\ChannelOrders;
use Modules\Channels\Support\ChannelOrderRejected;
use Modules\Market\Models\MarketOrder;
use Modules\Market\Models\Store;
use Modules\Market\Services\OrderView;
use Modules\Market\Services\SellerMenu;
use Modules\Market\Services\StoreMenu;

/** The restaurant's phone (partners' app): new orders, accept with a time, ready, busy, sold out. */
class PartnerController extends Controller
{
    public function __construct(private ChannelOrders $orders, private OrderView $view) {}

    public function index(Request $request): JsonResponse
    {
        $stores = Store::runBy($request->user())->where(fn ($q) => $q->where('is_active', true)->orWhere('is_partner', true))->orderBy('sort')->orderBy('id')->get();
        $waiting = SellerMenu::waiting($stores->where('is_partner', true)->values());
        $since = now((string) config('pos.timezone'))->startOfDay()->utc()->toImmutable();
        // Orders for later stay on the board until they are done, whatever day they were placed.
        $rows = $this->view->many(MarketOrder::with(['store', 'account'])->whereIn('store_id', $stores->pluck('id'))->where('created_at', '>=', $since->subDays(8))->latest('id')->limit(300)->get());
        $names = MarketOrder::with('account')->whereIn('uuid', array_column($rows, 'uuid'))->get()->mapWithKeys(fn (MarketOrder $o) => [$o->uuid => ['name' => $o->account?->name, 'phone' => $o->account?->localPhone()]]);
        $today = array_filter($rows, fn ($o) => $o['placed_at'] >= $since->toIso8601String() || ! in_array($o['state'], ['delivered', 'cancelled'], true));
        $done = array_filter($today, fn ($o) => $o['state'] === 'delivered');

        return response()->json([
            'stores' => $stores->map(fn (Store $s) => $s->toApp() + ['active' => $s->is_active, 'partner' => $s->is_partner, 'review' => $waiting[$s->id] ?? null, 'open_requested' => $s->open_requested_at !== null]),
            'orders' => array_values(array_map(fn ($o) => $o + ['customer' => $names[$o['uuid']] ?? null], $today)),
            'stats' => ['orders' => count(array_filter($today, fn ($o) => $o['state'] !== 'cancelled')), 'delivered' => count($done), 'sales' => array_sum(array_map(fn ($o) => $o['subtotal'] - $o['discount'], $done))],
        ]);
    }

    public function move(Request $request, string $uuid, string $action): JsonResponse
    {
        $order = MarketOrder::with('store')->where('uuid', $uuid)->whereIn('store_id', Store::runBy($request->user())->select('id'))->firstOrFail();
        $data = $request->validate(['minutes' => ['nullable', 'integer', 'between:5,180'], 'reason' => ['nullable', 'string', 'max:200']]);
        try {
            match ($action) {
                'accept' => $this->accept($order, $data['minutes'] ?? null, $request->user()->name),
                'ready' => $this->orders->markReady($uuid),
                'cancel' => $this->orders->cancelOrder($uuid, $data['reason'] ?? __('Cancelled by the restaurant'), $request->user()->id),
                // Only what the customer picks up themselves: the rest is handed over by the driver.
                'delivered' => $this->orders->find($uuid)?->address === null ? $this->orders->delivered($uuid) : abort(422, __('The driver marks this order delivered.')),
                default => abort(404),
            };
        } catch (ChannelOrderRejected $e) {
            return response()->json(['reason' => $e->reason, 'message' => $e->getMessage()], $e->status);
        }

        return $this->index($request);
    }

    private function accept(MarketOrder $order, ?int $minutes, string $by): void
    {
        $this->orders->acceptOrder($order->uuid, $by);
        $order->update(['prep_minutes' => $minutes]);
    }

    public function pause(Request $request, int $store): JsonResponse
    {
        $row = Store::runBy($request->user())->findOrFail($store);
        $minutes = (int) $request->validate(['minutes' => ['required', 'integer', 'in:0,15,30,60,120']])['minutes'];
        $row->update(['paused_until' => $minutes ? now()->addMinutes($minutes) : null]);
        Audit::log($minutes ? 'market_store.paused' : 'market_store.resumed', $row, ['minutes' => $minutes]);

        return $this->index($request);
    }

    public function menu(Request $request, int $store, StoreMenu $menu): JsonResponse
    {
        return response()->json(['sections' => $menu->sections(Store::runBy($request->user())->findOrFail($store))]);
    }

    /** Sold out or back in: the same switch as the cashier's, so the item changes everywhere. */
    public function availability(Request $request, int $store, int $product, StoreMenu $menu, ProductCatalog $catalog): JsonResponse
    {
        $row = Store::runBy($request->user())->findOrFail($store);
        $ids = [];
        foreach ($menu->sections($row) as $section) {
            foreach ($section['items'] as $item) {
                array_push($ids, $item['id'], ...array_column($item['variants'], 'id'));
            }
        }
        abort_unless(in_array($product, $ids, true), 404);
        $available = $request->validate(['available' => ['required', 'boolean']])['available'];
        $catalog->setAvailable($product, $available, $request->user()->id);

        return response()->json(['id' => $product, 'available' => (bool) $available]);
    }
}
