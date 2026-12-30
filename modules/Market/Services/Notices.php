<?php

namespace Modules\Market\Services;

use App\Models\Setting;
use Illuminate\Support\Traits\Localizable;
use Modules\Channels\Contracts\ChannelOrders;
use Modules\Market\Models\MarketOrder;
use Modules\Market\Models\Notice;

/** Tells customers what happened to their order, in the shop's language whoever moved it. */
class Notices
{
    use Localizable;

    public function __construct(private ChannelOrders $orders) {}

    public function orderMoved(string $uuid, string $state): void
    {
        $own = in_array($state, ['accepted', 'ready', 'out', 'delivered', 'cancelled'], true) ? MarketOrder::with('store')->where('uuid', $uuid)->whereNotNull('account_id')->first() : null;
        $order = $own ? $this->orders->find($uuid) : null;
        // An errand is accepted and ready the moment it is asked for; "ready" matters to who picks it up themselves.
        if (! $order || ($own->kind === 'errand' && in_array($state, ['accepted', 'ready'], true)) || ($state === 'ready' && $order->address !== null)) {
            return;
        }
        $this->speak(function () use ($own, $order, $state, $uuid) {
            $from = $own->store?->name ?? __('Your errand');
            [$title, $body] = match ($state) {
                'accepted' => [__(':store is preparing your order', ['store' => $from]), $own->prep_minutes ? __('Ready in about :minutes minutes.', ['minutes' => $own->prep_minutes]) : null],
                'ready' => [__('Your order is ready to pick up'), $from],
                'out' => [__('The driver is on the way to you'), $order->courier ? $from.' · '.$order->courier : $from],
                'delivered' => [__('Your order has arrived'), $own->kind === 'errand' ? $from : __('Enjoy! Tell us how it was.')],
                'cancelled' => [__('Your order was cancelled'), $order->cancelReason],
            };
            Notice::tell($own->account_id, $state, $title, $body, $uuid, "$uuid:$state");
        });
    }

    /** @template T @param callable(): T $say @return T */
    public function speak(callable $say): mixed
    {
        return $this->withLocale((string) Setting::get('locale.default', config('app.locale')), $say);
    }
}
