<?php

namespace Modules\Market\Services;

use App\Core\Audit\Audit;
use App\Core\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Channels\Contracts\ChannelOrders;
use Modules\Market\Models\Due;
use Modules\Market\Models\MarketOrder;
use Modules\Market\Models\Store;

/**
 * What the shop owes each outside seller. A delivered order adds its food less the commission; money handed over takes
 * it off. When the customer picks up and pays at the store, the store holds the cash and owes the commission.
 */
class Dues
{
    public function __construct(private ChannelOrders $orders) {}

    /** Once per order, whichever of "delivered" and "paid" comes first. */
    public function sale(string $uuid): void
    {
        $own = MarketOrder::with(['store', 'coupon'])->where('uuid', $uuid)->where('kind', 'store')->first();
        if (! $own?->store?->is_partner || ! ($order = $this->orders->find($uuid))) {
            return;
        }
        // The store pays for its own offer; a code is the management's gift.
        $gift = $own->coupon?->isFood() ? $own->discount : 0;
        $sales = $own->subtotal - ($own->discount - $gift);
        $commission = Money::percent($sales, (string) $own->store->commission);
        $atStore = $order->address === null && ! $order->paid && ! $order->prepaid;

        Due::insertOrIgnore([
            'store_id' => $own->store_id, 'kind' => 'sale', 'order_uuid' => $uuid, 'number' => $order->number, 'sales' => $sales, 'commission' => $commission,
            'amount' => $atStore ? $gift - $commission : $sales - $commission, 'cash_at_store' => $atStore, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Money handed over (or taken, when negative), or a correction. */
    public function record(Store $store, string $kind, int $amount, ?string $note, int $userId): Due
    {
        return DB::transaction(function () use ($store, $kind, $amount, $note, $userId) {
            // Paying the store lowers what is owed to it.
            $due = Due::create(['store_id' => $store->id, 'kind' => $kind, 'amount' => $kind === 'payment' ? -$amount : $amount, 'note' => $note, 'user_id' => $userId]);
            Audit::log('market_dues.'.$kind, $due, ['store' => $store->name, 'amount' => $amount, 'note' => $note], $userId);

            return $due;
        });
    }

    public function balance(Store $store): int
    {
        return (int) Due::where('store_id', $store->id)->sum('amount');
    }

    /** @return array<int, int> store → what it is owed */
    public function balances(): array
    {
        return Due::selectRaw('store_id, sum(amount) as total')->groupBy('store_id')->pluck('total', 'store_id')->map(fn ($t) => (int) $t)->all();
    }

    /** One month ("2026-12") in the shop's time. */
    public function statement(Store $store, ?string $month = null): array
    {
        $zone = (string) config('pos.timezone');
        $from = $month ? CarbonImmutable::createFromFormat('!Y-m', $month, $zone) : CarbonImmutable::now($zone)->startOfMonth();
        [$start, $end] = [$from->utc(), $from->addMonth()->utc()];
        $all = Due::where('store_id', $store->id);
        $rows = (clone $all)->where('created_at', '>=', $start)->where('created_at', '<', $end)->latest('id')->get();
        $sales = $rows->where('kind', 'sale');

        return [
            'month' => $from->format('Y-m'), 'commission_percent' => (float) $store->commission,
            'balance' => $this->balance($store), 'before' => (int) (clone $all)->where('created_at', '<', $start)->sum('amount'),
            'orders' => $sales->count(), 'sales' => (int) $sales->sum('sales'), 'commission' => (int) $sales->sum('commission'),
            'paid' => -(int) $rows->where('kind', 'payment')->sum('amount'), 'cash_at_store' => (int) $sales->where('cash_at_store', true)->sum('sales'),
            'rows' => $rows->map(fn (Due $d) => $d->toApp())->values(),
        ];
    }
}
