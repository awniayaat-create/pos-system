<?php

namespace Modules\Market\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Channels\Contracts\ChannelOrders;
use Modules\Channels\Support\ChannelOrderRejected;
use Modules\Market\Models\Account;
use Modules\Market\Models\MarketOrder;
use Modules\Market\Models\Store;
use Modules\Market\Services\Basket;
use Modules\Market\Services\MarketChannel;
use Modules\Market\Support\MarketRejected;

/**
 * An order from the app. It becomes a channel order ("qalaa"), so the cashier's board, the kitchen,
 * the drivers and the register treat it like any delivery order.
 */
class PlaceOrder
{
    public function __construct(private ChannelOrders $orders, private Basket $basket, private MarketChannel $channel) {}

    /**
     * @param  array{key: string, lines: list<array>, pickup?: bool, address_id?: ?int, code?: ?string, note?: ?string, due_at?: ?string, total: int}  $data
     *
     * @throws MarketRejected|ChannelOrderRejected
     */
    public function __invoke(Account $account, Store $store, array $data): MarketOrder
    {
        $pickup = (bool) ($data['pickup'] ?? false);
        $address = $pickup ? null : $account->addresses()->find($data['address_id'] ?? null);
        if (! $pickup && ! $address) {
            throw new MarketRejected('address', __('Pick the delivery address.'));
        }

        return DB::transaction(function () use ($account, $store, $data, $pickup, $address) {
            // The phone sent it twice (a lost answer): the first order stands.
            Account::whereKey($account->id)->lockForUpdate()->first();
            if ($existing = $account->orders()->where('client_key', $data['key'])->first()) {
                return $existing;
            }

            $quote = $this->basket->quote($store, $data['lines'], $pickup, $address?->lat, $address?->lng, $data['code'] ?? null, $account, $data['due_at'] ?? null);
            if ($quote['problem']) {
                throw new MarketRejected($quote['problem']['reason'], $quote['problem']['message']);
            }
            if (filled($data['code'] ?? null) && $quote['coupon_error']) {
                throw new MarketRejected('coupon', $quote['coupon_error']);
            }
            if ($quote['total'] !== (int) $data['total']) {
                throw new MarketRejected('price_changed', __('The price changed: check the new total and confirm again.'), ['quote' => $quote], 409);
            }

            $order = $this->orders->place($this->channel->ready(), [
                'customer_id' => $this->channel->customerFor($account),
                'customer_name' => $account->name,
                'customer_phone' => $account->localPhone(),
                'address' => $address?->full(),
                'lat' => $address?->lat,
                'lng' => $address?->lng,
                // The cashier's board and the kitchen ticket say which store it is for.
                'note' => mb_substr(implode(' · ', array_filter([$store->name, $pickup ? __('Pickup from the shop') : null, $data['note'] ?? null])), 0, 500),
                'due_at' => $data['due_at'] ?? null,
                'delivery_fee_amount' => $quote['delivery_fee'],
                'discount' => $quote['discount'],
                'lines' => array_map(fn ($l) => ['product_id' => (int) $l['product_id'], 'quantity' => (int) $l['quantity'], 'note' => $l['note'] ?? null, 'option_ids' => $l['option_ids'] ?? []], $data['lines']),
            ]);

            return MarketOrder::create([
                'uuid' => $order->uuid, 'account_id' => $account->id, 'store_id' => $store->id, 'coupon_id' => $quote['coupon_id'],
                'client_key' => $data['key'], 'subtotal' => $order->total - $order->fee() + $quote['discount'], 'delivery_fee' => $order->fee(), 'discount' => $quote['discount'],
            ]);
        });
    }
}
