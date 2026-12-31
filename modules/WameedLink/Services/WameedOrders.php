<?php

namespace Modules\WameedLink\Services;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Modules\Channels\Contracts\ChannelOrders;
use Modules\Channels\Support\ChannelOrderRejected;
use Modules\WameedLink\Models\WameedOrder;
use Modules\WameedLink\Support\Link;

/**
 * App orders, both ways. They come in as orders of the "wameed" channel, so the board, the kitchen and the register
 * treat them like any delivery order; what the till does goes back, and what the driver does comes in.
 */
class WameedOrders
{
    public function __construct(private WameedApi $api, private ChannelOrders $orders) {}

    /** @return int how many are new here */
    public function sync(): int
    {
        foreach (WameedOrder::whereNotNull('want')->orderBy('id')->limit(100)->get() as $row) {
            $this->push($row);
        }
        $ask = ['following' => WameedOrder::where('done', false)->orderBy('id')->limit(300)->pluck('uuid')->all()];
        // "Busy" on the till's board closes the store in the app too. Only a change is told: the phone app can say it as well.
        $paused = $this->orders->pausedUntil(Link::CHANNEL)?->toIso8601String();
        $told = Link::state()['paused_until'];
        if ($paused !== $told && ($paused !== null || CarbonImmutable::parse($told)->isFuture())) {
            $ask['paused_until'] = $paused;
        }
        $rows = $this->api->http()->post('orders', $ask)->throw()->json('orders');
        Link::remember(['paused_until' => $paused]);

        return count(array_filter($rows, fn (array $row) => $this->take($row)));
    }

    /** What the till did, told to Wameed. No connection: it stays written down. */
    public function push(WameedOrder $row): void
    {
        $want = $row->want;
        try {
            $answer = $this->api->http()->post('orders/'.$row->uuid, ['state' => $want, 'reason' => $row->reason]);
        } catch (ConnectionException $e) {
            $row->update(['attempts' => $row->attempts + 1]);

            return;
        }
        if ($answer->successful()) {
            $state = $answer->json('state');
            // The till may have moved it on while this was on its way.
            WameedOrder::whereKey($row->id)->where('want', $want)->update(['want' => null, 'reason' => null]);
            $row->refresh()->update(['state' => $state, 'attempts' => 0, 'done' => $row->want === null && $state === $want && in_array($state, ['delivered', 'cancelled'], true)]);
        } elseif (in_array($answer->status(), [404, 409, 422], true)) {
            $row->update(['want' => null, 'error' => mb_substr((string) $answer->json('message'), 0, 250), 'attempts' => 0]);
        } else {
            $row->update(['attempts' => $row->attempts + 1]);
        }
    }

    /** @return bool whether it is new here */
    private function take(array $o): bool
    {
        $row = WameedOrder::where('uuid', $o['uuid'])->first();
        if (! $row && in_array($o['state'], ['delivered', 'cancelled'], true)) {
            return false;
        }
        $new = ! $row;
        // Written down first, so that the steps below are not told back.
        $row ??= new WameedOrder(['uuid' => $o['uuid'], 'number' => $o['number']]);
        $row->fill(['state' => $o['state']])->save();

        $order = $this->orders->findExternal(Link::CHANNEL, $o['uuid']) ?? $this->orders->takeIn(Link::CHANNEL, [
            'external_id' => $o['uuid'],
            'customer_name' => $o['customer']['name'], 'customer_phone' => $o['customer']['phone'], 'address' => $o['customer']['address'],
            'note' => mb_substr(implode(' · ', array_filter([$o['number'], $o['pickup'] ? __('The customer picks it up') : null, $o['note']])), 0, 500),
            // The driver brings the money to Wameed, which pays the shop; picked up, it is paid here.
            'prepaid' => $o['paid'], 'due_at' => $o['due_at'], 'discount' => $o['discount'],
            'lines' => array_map(fn ($l) => ['product_id' => $l['ref'] === null ? null : (int) $l['ref']] + $l, $o['lines']),
        ]);
        try {
            $this->follow($order->uuid, $o);
        } catch (ChannelOrderRejected $e) {
            $row->update(['error' => mb_substr($e->getMessage(), 0, 250)]);
        }
        $row->refresh()->update(['done' => $row->want === null && in_array($o['state'], ['delivered', 'cancelled'], true)]);

        return $new;
    }

    /** Brings the order here to where it is at Wameed, never back. */
    private function follow(string $uuid, array $o): void
    {
        $order = $this->orders->find($uuid);
        if ($order->state === 'cancelled') {
            return;
        }
        if ($o['state'] === 'cancelled') {
            $this->orders->cancelOrder($uuid, $o['cancel_reason'] ?: __('Cancelled in Wameed'));

            return;
        }
        $rank = WameedOrder::RANK;
        foreach (['accepted', 'ready', 'out', 'delivered'] as $step) {
            if ($rank[$order->state] >= $rank[$step] || $rank[$step] > $rank[$o['state']] || ($step === 'out' && $o['pickup'])) {
                continue;
            }
            $order = match ($step) {
                'accepted' => $this->orders->acceptOrder($uuid, 'Wameed'),
                'ready' => $this->orders->markReady($uuid),
                'out' => $this->orders->dispatch($uuid, $o['courier'] ?? 'Wameed'),
                'delivered' => $this->orders->delivered($uuid),
            };
        }
    }
}
