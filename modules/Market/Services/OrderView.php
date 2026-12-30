<?php

namespace Modules\Market\Services;

use Illuminate\Support\Collection;
use Modules\Channels\Contracts\ChannelOrders;
use Modules\Channels\Data\ChannelOrderData;
use Modules\Delivery\Contracts\DriverTracking;
use Modules\Market\Models\MarketOrder;

/** An order as the customer and the restaurant see it. */
class OrderView
{
    public function __construct(private ChannelOrders $orders, private DriverTracking $tracking) {}

    /**
     * @param  Collection<int, MarketOrder>  $orders
     * @return list<array>
     */
    public function many(Collection $orders): array
    {
        $orders->loadMissing(['store', 'problem.coupon']);
        $data = $this->orders->findMany($orders->pluck('uuid')->all());

        return $orders->filter(fn (MarketOrder $o) => isset($data[$o->uuid]))->map(fn (MarketOrder $o) => $this->row($o, $data[$o->uuid]))->values()->all();
    }

    /** One order with its driver, for the tracking page. */
    public function one(MarketOrder $order, ?ChannelOrderData $data = null): array
    {
        $data ??= $this->orders->find($order->uuid) ?? abort(404);

        return $this->row($order, $data) + ['driver' => in_array($data->state, ['out', 'delivered'], true) ? $this->tracking->forOrder($order->uuid) ?? ($data->courier ? ['name' => $data->courier, 'phone' => null, 'lat' => null, 'lng' => null, 'at' => null] : null) : null];
    }

    private function row(MarketOrder $order, ChannelOrderData $data): array
    {
        $store = $order->store;

        return [
            'uuid' => $order->uuid, 'number' => $data->number, 'kind' => $order->kind, 'state' => $data->state, 'pickup' => $data->address === null,
            'store' => $store ? ['id' => $store->id, 'name' => $store->name, 'logo' => $store->logoUrl(), 'art' => $store->art, 'color' => $store->color, 'phone' => $store->phone, 'lat' => $store->lat, 'lng' => $store->lng] : null,
            'lines' => array_values(array_map(fn ($l) => [
                'product_id' => $l['product_id'], 'name' => $l['name'], 'quantity' => (int) $l['quantity'], 'unit_price' => $l['unit_price'],
                'note' => $l['note'] ?: null, 'options' => $l['options'] ?? [],
            ], array_filter($data->lines, fn ($l) => empty($l['fee'])))),
            'subtotal' => $order->subtotal, 'discount' => $order->discount, 'delivery_fee' => $order->delivery_fee, 'total' => $data->total,
            'address' => $data->address, 'lat' => $data->lat, 'lng' => $data->lng, 'note' => self::ownNote($data->note, $store?->name), 'errand' => $order->errand,
            'placed_at' => $data->placedAt->toIso8601String(), 'due_at' => $data->dueAt?->toIso8601String(), 'times' => $data->times,
            'arrives_at' => $this->arrival($order, $data), 'can_cancel' => $data->state === 'new', 'cancel_reason' => $data->cancelReason,
            'stars' => $order->stars, 'driver_stars' => $order->driver_stars, 'problem' => $order->problem?->toApp(),
        ];
    }

    /** The channel order's note starts with the store's name, for the cashier; the customer sees what they wrote. */
    public static function ownNote(?string $note, ?string $store): ?string
    {
        return $store && $note !== null && str_starts_with($note, $store) ? (ltrim(mb_substr($note, mb_strlen($store)), ' ·') ?: null) : $note;
    }

    /** When it should arrive: what the restaurant said (or its usual time), plus the ride. */
    private function arrival(MarketOrder $order, ChannelOrderData $data): ?string
    {
        if (in_array($data->state, ['delivered', 'cancelled'], true)) {
            return null;
        }
        if ($data->dueAt) {
            return $data->dueAt->toIso8601String();
        }
        $km = $data->lat !== null ? $order->store?->distanceTo($data->lat, $data->lng) : null;
        $ride = $data->address === null ? 0 : (int) round(8 + ($km ?? 3) * 2.5);
        if ($data->state === 'out') {
            return isset($data->times['out']) ? now()->parse($data->times['out'])->addMinutes($ride)->toIso8601String() : null;
        }
        $cook = $order->prep_minutes ?? (int) round((($order->store?->prep_min ?? 0) + ($order->store?->prep_max ?? 0)) / 2);
        $from = isset($data->times['accepted']) ? now()->parse($data->times['accepted']) : $data->placedAt;

        return $from->addMinutes($cook + $ride)->toIso8601String();
    }
}
