<?php

namespace Modules\Market\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Channels\Contracts\ChannelOrders;
use Modules\Market\Models\Account;
use Modules\Market\Models\MarketOrder;
use Modules\Market\Models\Repeat;
use Modules\Market\Services\Basket;
use Modules\Market\Support\MarketRejected;

/** Makes an order the customer placed before come again every week, at a total they see now. */
class SaveRepeat
{
    private const MOST = 10;

    public function __construct(private ChannelOrders $orders, private Basket $basket) {}

    /**
     * What it would cost each time: no codes, since they are used once.
     *
     * @throws MarketRejected
     */
    public function quote(Account $account, MarketOrder $order, ?int $addressId): array
    {
        $data = $this->orders->find($order->uuid);
        if (! $order->store || ! $data) {
            throw new MarketRejected('store', __('This order cannot be repeated.'));
        }
        $pickup = $data->address === null;
        $address = $pickup ? null : $account->addresses()->find($addressId);
        if (! $pickup && ! $address) {
            throw new MarketRejected('address', __('Pick the delivery address.'));
        }
        $items = array_values(array_filter($data->lines, fn ($l) => empty($l['fee'])));
        $lines = array_map(fn ($l) => ['product_id' => (int) $l['product_id'], 'quantity' => (int) $l['quantity'], 'option_ids' => array_column($l['options'] ?? [], 'id'), 'note' => $l['note'] ?: null], $items);
        $summary = mb_substr(implode('، ', array_map(fn ($l) => (int) $l['quantity'] > 1 ? (int) $l['quantity'].' × '.$l['name'] : $l['name'], $items)), 0, 200);

        return ['pickup' => $pickup, 'address_id' => $address?->id, 'lines' => $lines, 'summary' => $summary]
            + ['quote' => $this->basket->quote($order->store, $lines, $pickup, $address?->lat, $address?->lng)];
    }

    /**
     * @param  array{address_id?: ?int, days: list<int>, time: string, total: int}  $data
     *
     * @throws MarketRejected
     */
    public function __invoke(Account $account, MarketOrder $order, array $data): Repeat
    {
        return DB::transaction(function () use ($account, $order, $data) {
            Account::whereKey($account->id)->lockForUpdate()->first();
            if ($account->repeats()->count() >= self::MOST) {
                throw new MarketRejected('many', __('You have too many weekly orders: delete one first.'));
            }
            $made = $this->quote($account, $order, $data['address_id'] ?? null);
            $quote = $made['quote'];
            // Closed right now is fine; what it orders and where to must hold.
            if ($quote['problem'] && in_array($quote['problem']['reason'], ['too_far', 'min_order'], true)) {
                throw new MarketRejected($quote['problem']['reason'], $quote['problem']['message']);
            }
            if ($quote['total'] !== (int) $data['total']) {
                throw new MarketRejected('price_changed', __('The price changed: check the new total and confirm again.'), ['quote' => $quote], 409);
            }
            $repeat = $account->repeats()->make([
                'store_id' => $order->store_id, 'address_id' => $made['address_id'], 'pickup' => $made['pickup'], 'lines' => $made['lines'], 'summary' => $made['summary'],
                'days' => array_values(array_unique(array_map('intval', $data['days']))), 'time' => $data['time'], 'total' => $quote['total'], 'is_active' => true,
            ]);
            $this->checkHours($repeat);
            $repeat->next_at = $repeat->following();
            $repeat->save();

            return $repeat;
        });
    }

    /** @throws MarketRejected when the store is closed on one of its days */
    public function checkHours(Repeat $repeat): void
    {
        foreach ($repeat->days as $day) {
            $at = now((string) config('pos.timezone'))->toImmutable()->next($day)->setTimeFromTimeString($repeat->time);
            if (! $repeat->store->inHours($at)) {
                throw new MarketRejected('closed', __('The store is closed at that time.'));
            }
        }
    }
}
