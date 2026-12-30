<?php

namespace Modules\Market\Actions;

use App\Core\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Channels\Support\ChannelOrderRejected;
use Modules\Market\Models\Notice;
use Modules\Market\Models\Repeat;
use Modules\Market\Services\AppServices;
use Modules\Market\Services\Basket;
use Modules\Market\Services\Notices;
use Modules\Market\Support\MarketRejected;

/** Places the weekly orders whose time is near. It never pays more than the customer agreed to: it asks instead. */
class RunRepeats
{
    public function __construct(private AppServices $services, private PlaceOrder $place, private Basket $basket, private Notices $notices) {}

    /** @return int how many were ordered */
    public function __invoke(): int
    {
        if (! $this->services->on('enabled') || ! $this->services->on('repeat')) {
            return 0;
        }
        $made = 0;
        $due = Repeat::where('is_active', true)->where('next_at', '<=', now()->addMinutes(Repeat::LEAD_MINUTES))->orderBy('next_at')->limit(200)->pluck('id');
        foreach ($due as $id) {
            $made += (int) $this->notices->speak(fn () => $this->run($id));
        }

        return $made;
    }

    private function run(int $id): bool
    {
        return DB::transaction(function () use ($id) {
            $repeat = Repeat::with(['account', 'store', 'address'])->lockForUpdate()->find($id);
            if (! $repeat?->is_active || ! $repeat->next_at || $repeat->next_at > now()->addMinutes(Repeat::LEAD_MINUTES)) {
                return false; // another run took it
            }
            $at = $repeat->next_at;
            try {
                if ($repeat->account->is_blocked) {
                    throw new MarketRejected('blocked', __('This account is disabled.'));
                }
                if ($at->isPast()) {
                    throw new MarketRejected('missed', __('It was not sent in time.')); // the server was down
                }
                if (! $repeat->pickup && ! $repeat->address) {
                    throw new MarketRejected('address', __('Its address was deleted.'));
                }
                $quote = $this->basket->quote($repeat->store, $repeat->lines, $repeat->pickup, $repeat->address?->lat, $repeat->address?->lng, null, $repeat->account, $at->toIso8601String());
                if ($quote['total'] > $repeat->total) {
                    throw new MarketRejected('price', __('The price is now :new instead of :old: agree to it to go on.', ['new' => Money::format($quote['total']), 'old' => Money::format($repeat->total)]));
                }
                // Its own transaction: a refused order must not take the notice below with it.
                $order = DB::transaction(fn () => ($this->place)($repeat->account, $repeat->store, [
                    'key' => 'repeat-'.$repeat->id.'-'.$at->format('YmdHi'), 'lines' => $repeat->lines, 'pickup' => $repeat->pickup, 'address_id' => $repeat->address_id,
                    'note' => $repeat->note, 'due_at' => $at->toIso8601String(), 'total' => $quote['total'],
                ]));
            } catch (ChannelOrderRejected $e) {
                if ($e->status === 429 || ($e->status === 503 && $e->reason === 'paused')) {
                    return false; // busy: the next run tries again until its time comes
                }

                return $this->skip($repeat, $at, $e->getMessage());
            } catch (MarketRejected $e) {
                return $this->skip($repeat, $at, $e->getMessage());
            }
            $repeat->update(['next_at' => $repeat->following($at->addMinute()), 'problem' => null]);
            Notice::tell($repeat->account_id, 'repeat', __('Your weekly order from :store was sent', ['store' => $repeat->store->name]),
                __('It comes at :time, for :amount. You can cancel it until the store starts on it.', ['time' => $repeat->time, 'amount' => Money::format($quote['total'])]), $order->uuid, 'repeat:'.$order->uuid);

            return true;
        });
    }

    private function skip(Repeat $repeat, CarbonImmutable $at, string $why): bool
    {
        $next = $repeat->following(max($at->addMinute(), CarbonImmutable::now()->addMinutes(Repeat::LEAD_MINUTES)));
        $repeat->update(['next_at' => $next, 'problem' => mb_substr($why, 0, 300)]);
        Notice::tell($repeat->account_id, 'repeat', __('Your weekly order from :store was not sent', ['store' => $repeat->store->name]), $why, null, 'repeat:'.$repeat->id.':'.$at->format('YmdHi'));

        return false;
    }
}
