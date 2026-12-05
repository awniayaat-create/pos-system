<?php

namespace Modules\Inventory\Services;

use App\Core\Money\Money;
use Modules\Inventory\Models\StockLot;

/**
 * Lots follow the ledger: goods leaving a shelf come out of the lot that expires
 * first (FEFO); goods arriving bring their lot (a receipt) or the lots they left
 * (a transfer). Stock bought without a lot is simply not tracked by lot.
 */
class StockLots
{
    /** @return list<array{code: ?string, expires_on: ?string, milli: int}> what was taken, lot by lot */
    public function take(int $productId, int $locationId, int $milli): array
    {
        $taken = [];
        $lots = StockLot::where('product_id', $productId)->where('location_id', $locationId)->where('quantity', '>', 0)
            ->orderByRaw('expires_on IS NULL')->orderBy('expires_on')->orderBy('id')->lockForUpdate()->get();
        foreach ($lots as $lot) {
            if ($milli <= 0) {
                break;
            }
            $have = Money::fromMajor((string) $lot->quantity, 3);
            $use = min($have, $milli);
            $lot->update(['quantity' => Money::toMajor($have - $use, 3)]);
            $taken[] = ['code' => $lot->code, 'expires_on' => $lot->expires_on?->toDateString(), 'milli' => $use];
            $milli -= $use;
        }

        return $taken;
    }

    public function put(int $productId, int $locationId, ?string $code, ?string $expiresOn, int $milli): void
    {
        if ($milli <= 0 || (! $code && ! $expiresOn)) {
            return;
        }
        $lot = StockLot::where(['product_id' => $productId, 'location_id' => $locationId, 'code' => $code, 'expires_on' => $expiresOn])->lockForUpdate()->first()
            ?? new StockLot(['product_id' => $productId, 'location_id' => $locationId, 'code' => $code, 'expires_on' => $expiresOn, 'quantity' => '0']);
        $lot->quantity = Money::toMajor(Money::fromMajor((string) $lot->quantity, 3) + $milli, 3);
        $lot->save();
    }

    /** @return array{expired: int, soon: int} lots still on a shelf */
    public function counts(int $days): array
    {
        $today = now(config('pos.timezone'))->toDateString();
        $q = StockLot::where('quantity', '>', 0)->whereNotNull('expires_on');

        return [
            'expired' => (clone $q)->where('expires_on', '<', $today)->count(),
            'soon' => (clone $q)->whereBetween('expires_on', [$today, now(config('pos.timezone'))->addDays($days)->toDateString()])->count(),
        ];
    }
}
