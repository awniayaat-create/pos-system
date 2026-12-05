<?php

namespace Modules\Currencies\Services;

use App\Core\Audit\Audit;
use App\Core\Money\Money;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Contracts\ProductCatalog;

/** The day's rate for each foreign currency, and the local prices of products priced in it. */
class ExchangeRates
{
    public function __construct(private ProductCatalog $catalog) {}

    /** @return array<string, string> currency => rate, for currencies that have one */
    public function current(): array
    {
        $latest = DB::table('exchange_rates')->selectRaw('MAX(id) as id')->groupBy('currency')->pluck('id');

        return DB::table('exchange_rates')->whereIn('id', $latest)->pluck('rate', 'currency')
            ->map(fn ($r) => rtrim(rtrim(number_format((float) $r, 6, '.', ''), '0'), '.'))->all();
    }

    public function rate(string $currency): ?string
    {
        return $this->current()[$currency] ?? null;
    }

    /** A new rate: recorded, and every product priced in that currency gets its new local price. Returns how many changed. */
    public function set(string $currency, string $rate, ?int $userId, ?string $note = null): int
    {
        return DB::transaction(function () use ($currency, $rate, $userId, $note) {
            $old = $this->rate($currency);
            DB::table('exchange_rates')->insert(['currency' => $currency, 'rate' => $rate, 'user_id' => $userId, 'note' => $note, 'created_at' => now()]);
            Audit::log('currency.rate_set', null, ['currency' => $currency, 'from' => $old, 'to' => $rate], $userId);

            return $this->reprice($currency);
        });
    }

    /** Local price of a foreign price at today's rate, rounded to the shop's step (250 IQD). */
    public function localPrice(int $foreignMinor, string $currency, ?string $rate = null): ?int
    {
        $rate ??= $this->rate($currency);
        $spec = config('pos.foreign_currencies.'.$currency);
        if ($rate === null || ! $spec) {
            return null;
        }

        return Money::roundTo(Money::convert($foreignMinor, $spec['decimals'], $rate), (int) Setting::get('currencies.round_to', 250));
    }

    public function reprice(string $currency): int
    {
        $changed = 0;
        $products = $this->catalog->findMany(DB::table('foreign_prices')->where('currency', $currency)->pluck('product_id')->all());
        foreach (DB::table('foreign_prices')->where('currency', $currency)->get() as $row) {
            $price = $this->localPrice((int) $row->amount, $currency);
            if ($price !== null && isset($products[$row->product_id]) && $products[$row->product_id]->price !== $price) {
                $this->catalog->setPrice($row->product_id, $price, 'exchange rate');
                $changed++;
            }
        }

        return $changed;
    }
}
