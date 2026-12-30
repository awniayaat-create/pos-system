<?php

namespace Modules\Market\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Channels\Contracts\ChannelOrders;
use Modules\Channels\Support\ChannelOrderRejected;
use Modules\Market\Models\Account;
use Modules\Market\Models\MarketOrder;
use Modules\Market\Services\Errands;
use Modules\Market\Services\MarketChannel;
use Modules\Market\Support\MarketRejected;

/**
 * "Fazaa": a driver takes something from one place to another, or buys it on the way. It is a channel
 * order that carries only the delivery fee; there is nothing to cook, so it is ready for a driver at once.
 */
class PlaceErrand
{
    public function __construct(private ChannelOrders $orders, private Errands $errands, private MarketChannel $channel) {}

    /**
     * @param  array{key: string, type: string, what: string, pickup: array, dropoff: array, fee: int}  $data
     *
     * @throws MarketRejected|ChannelOrderRejected
     */
    public function __invoke(Account $account, array $data): MarketOrder
    {
        return DB::transaction(function () use ($account, $data) {
            Account::whereKey($account->id)->lockForUpdate()->first();
            if ($existing = $account->orders()->where('client_key', $data['key'])->first()) {
                return $existing;
            }
            $quote = $this->errands->quote($data['pickup'], $data['dropoff']);
            if ($quote['problem']) {
                throw new MarketRejected($quote['problem']['reason'], $quote['problem']['message']);
            }
            if ($quote['fee'] !== (int) $data['fee']) {
                throw new MarketRejected('price_changed', __('The price changed: check the new total and confirm again.'), ['quote' => $quote], 409);
            }

            $kind = $data['type'] === 'buy' ? __('Buy and deliver') : __('Pick up and deliver');
            $order = $this->orders->place($this->channel->ready(), [
                'customer_id' => $this->channel->customerFor($account),
                'customer_name' => $account->name,
                'customer_phone' => $data['dropoff']['phone'] ?? null ?: $account->localPhone(),
                'address' => $data['dropoff']['address'],
                'lat' => $data['dropoff']['lat'] ?? null,
                'lng' => $data['dropoff']['lng'] ?? null,
                'note' => mb_substr(implode(' · ', [$kind, $data['what'], __('From: :place', ['place' => $data['pickup']['address']])]), 0, 500),
                'delivery_fee_amount' => $quote['fee'],
                'service_only' => true,
                'lines' => [],
            ]);
            if ($order->state === 'new') {
                $this->orders->acceptOrder($order->uuid);
            }
            $this->orders->markReady($order->uuid);

            return MarketOrder::create([
                'uuid' => $order->uuid, 'account_id' => $account->id, 'kind' => 'errand', 'client_key' => $data['key'], 'delivery_fee' => $order->fee(),
                'errand' => ['type' => $data['type'], 'what' => $data['what'], 'pickup' => $data['pickup']],
            ]);
        });
    }
}
