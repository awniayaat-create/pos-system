<?php

namespace Modules\SelfOrder\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Channels\Contracts\ChannelOrders;
use Modules\Channels\Support\ChannelOrderRejected;
use Modules\SelfOrder\Actions\PlaceSelfOrder;
use Modules\SelfOrder\Models\OrderPoint;

/** The menu a customer opens from a table's QR code or on a kiosk. */
class MenuController extends Controller
{
    public function show(string $token, ProductCatalog $catalog): Response
    {
        $point = $this->point($token);
        $pos = $catalog->posCatalog();
        $showPrices = (bool) Setting::get('self_order.show_prices', true);

        return Inertia::render('SelfOrder::Menu', [
            'point' => ['name' => $point->name, 'kind' => $point->kind, 'token' => $token],
            'company' => ['name' => Setting::get('company.name') ?: config('app.name'), 'phone' => Setting::get('company.phone')],
            'categories' => array_values(array_map(fn ($c) => ['id' => $c['id'], 'name' => $c['name'], 'name_alt' => $c['name_alt'] ?? null, 'color' => $c['color'] ?? null], $pos['categories'])),
            'products' => array_values(array_map(fn ($p) => [
                'id' => $p['id'], 'name' => $p['name'], 'name_alt' => $p['name_alt'], 'category_id' => $p['category_id'],
                'price' => $showPrices ? $p['price'] : null, 'image' => $p['image'], 'color' => $p['color'],
                'available' => $p['available'], 'parent_id' => $p['parent_id'], 'variant' => $p['variant'],
            ], array_filter($pos['products'], fn ($p) => ! $p['weighable']))),
            'afterText' => (string) Setting::get('self_order.after_text', ''),
        ]);
    }

    public function store(Request $request, string $token, PlaceSelfOrder $place): JsonResponse
    {
        $point = $this->point($token);
        $data = $request->validate([
            'lines' => ['required', 'array', 'min:1', 'max:60'],
            'lines.*.product_id' => ['required', 'integer'],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:50'],
            'lines.*.note' => ['nullable', 'string', 'max:120'],
            'name' => ['nullable', 'string', 'max:60'],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+ ]+$/'],
            'takeaway' => ['boolean'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);

        try {
            $order = $place($point, $data);
        } catch (ChannelOrderRejected $e) {
            return response()->json(['message' => $e->getMessage(), 'reason' => $e->reason] + $e->details, $e->status);
        }

        return response()->json(['order' => $this->present($order->toArray()), 'status_url' => route('self-order.orders.status', [$token, $order->uuid])], 201);
    }

    /** The customer's phone follows the order: received, being prepared, ready. */
    public function status(string $token, string $uuid, ChannelOrders $orders): JsonResponse
    {
        $this->point($token);
        $order = $orders->find($uuid);
        abort_unless($order && $order->channel === PlaceSelfOrder::CHANNEL, 404);

        return response()->json(['order' => $this->present($order->toArray())]);
    }

    private function present(array $order): array
    {
        return [
            'uuid' => $order['uuid'], 'number' => $order['number'], 'state' => $order['state'], 'total' => $order['total'], 'paid' => $order['paid'],
            'lines' => array_map(fn ($l) => ['name' => $l['name'], 'quantity' => (string) (float) $l['quantity'], 'note' => $l['note'] ?? null], $order['lines']),
        ];
    }

    private function point(string $token): OrderPoint
    {
        abort_unless((bool) Setting::get('self_order.enabled', true), 404);

        return OrderPoint::where('token', $token)->where('is_active', true)->firstOrFail();
    }
}
