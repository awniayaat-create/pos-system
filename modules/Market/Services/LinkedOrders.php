<?php

namespace Modules\Market\Services;

use Modules\Channels\Contracts\ChannelOrders;
use Modules\Channels\Data\ChannelOrderData;
use Modules\Market\Models\LinkItem;
use Modules\Market\Models\MarketOrder;
use Modules\Market\Models\Store;

/** A linked store's orders, in its own products and at what the store is paid for them. */
class LinkedOrders
{
    private const RANK = ['new' => 0, 'accepted' => 1, 'ready' => 2, 'out' => 3, 'delivered' => 4];

    public function __construct(private ChannelOrders $orders, private StoreMenu $menu) {}

    /**
     * @param  list<string>  $following  orders the store has and has not finished with
     * @return list<array>
     */
    public function for(Store $store, array $following): array
    {
        $own = MarketOrder::with(['coupon', 'account'])->where('store_id', $store->id)
            ->where(fn ($q) => $q->whereIn('uuid', $following)->orWhere('created_at', '>=', now()->subDays(8)))
            ->latest('id')->limit(300)->get()->keyBy('uuid');
        $orders = array_filter($this->orders->findMany($own->keys()->all()), fn (ChannelOrderData $o) => in_array($o->uuid, $following, true) || in_array($o->state, ['new', 'accepted', 'ready'], true));
        $refs = $orders ? $this->refs($store) : [];
        usort($orders, fn ($a, $b) => $a->placedAt <=> $b->placedAt);

        return array_map(fn (ChannelOrderData $o) => $this->row($store, $own[$o->uuid], $o, $refs), $orders);
    }

    /**
     * Moves it on, through the steps in between; an order that is already there or further stays.
     *
     * @return string where it is now
     */
    public function move(Store $store, string $uuid, string $state, ?string $reason): string
    {
        $own = MarketOrder::where('store_id', $store->id)->where('uuid', $uuid)->firstOrFail();
        $order = $this->orders->find($own->uuid) ?? abort(404);
        if ($state === 'cancelled') {
            return $this->orders->cancelOrder($uuid, $reason ?: __('Cancelled by the restaurant'))->state;
        }
        if ($order->state === 'cancelled') {
            return 'cancelled';
        }
        // Only what the customer picks up is finished at the store: the rest is handed over by the driver.
        abort_if($state === 'delivered' && $order->address !== null, 422, __('The driver marks this order delivered.'));
        foreach (['accepted' => 'acceptOrder', 'ready' => 'markReady', 'delivered' => 'delivered'] as $step => $do) {
            if (self::RANK[$order->state] < self::RANK[$step] && self::RANK[$step] <= self::RANK[$state]) {
                $order = $step === 'accepted' ? $this->orders->acceptOrder($uuid, $store->name) : $this->orders->{$do}($uuid);
            }
        }

        return $order->state;
    }

    private function row(Store $store, MarketOrder $own, ChannelOrderData $order, array $refs): array
    {
        $pickup = $order->address === null;
        // A code is the management's gift: the store is paid in full, except what the customer pays at its counter (Dues).
        $gift = ! $pickup && $own->coupon?->isFood() ? $own->discount : 0;

        return [
            'uuid' => $order->uuid, 'number' => $order->number, 'state' => $order->state, 'pickup' => $pickup, 'paid' => $order->prepaid || $order->paid || ! $pickup,
            'customer' => ['name' => $order->customerName, 'phone' => $order->customerPhone, 'address' => $order->address],
            'note' => OrderView::ownNote($order->note, $store->name), 'due_at' => $order->dueAt?->toIso8601String(), 'placed_at' => $order->placedAt->toIso8601String(),
            'courier' => $order->courier, 'cancel_reason' => $order->cancelReason, 'discount' => $own->discount - $gift,
            'lines' => array_values(array_map(fn ($l) => [
                'ref' => $refs[$l['product_id']] ?? null, 'name' => $l['name'], 'quantity' => (string) $l['quantity'], 'unit_price' => (int) $l['unit_price'],
                'note' => implode(' · ', array_filter([...array_column($l['options'] ?? [], 'name'), $l['note'] ?? null])) ?: null,
            ], array_filter($order->lines, fn ($l) => empty($l['fee'])))),
        ];
    }

    /** @return array<int, string> a product here → the store's own product */
    private function refs(Store $store): array
    {
        $rows = LinkItem::where('store_id', $store->id)->whereNotNull('product_id')->get()->keyBy('product_id');
        $out = $rows->map->ref->all();
        foreach ($this->menu->sections($store) as $section) {
            foreach ($section['items'] as $item) {
                $sizes = array_column($rows->get($item['id'])->data['sizes'] ?? [], 'ref', 'name');
                foreach ($item['variants'] as $variant) {
                    if (isset($sizes[$variant['name']])) {
                        $out[$variant['id']] = $sizes[$variant['name']];
                    }
                }
            }
        }

        return $out;
    }
}
