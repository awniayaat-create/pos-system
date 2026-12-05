<?php

namespace Modules\Inventory\Services;

use App\Core\Money\Money;
use Illuminate\Support\Facades\DB;
use Modules\Inventory\Models\StockLocation;
use Modules\Inventory\Models\StockMove;
use Modules\Inventory\Models\StockQuant;

/**
 * The only way stock changes: a move from one location to another, written
 * to the ledger, with the quantity on hand of internal locations updated in
 * the same transaction (rows locked, so parallel sales cannot lose updates).
 */
class StockLedger
{
    public function __construct(private StockLots $lots) {}

    /**
     * @param  string  $quantity  positive decimal ("1.250")
     * @param  array{type?: string, id?: int, reference?: string, reason?: string, user_id?: int, unit_cost?: int, done_at?: mixed, lot?: array{code: ?string, expires_on: ?string}}  $context
     */
    public function move(int $productId, StockLocation $from, StockLocation $to, string $quantity, array $context = []): StockMove
    {
        $milli = Money::fromMajor($quantity, 3);
        if ($milli <= 0) {
            throw new \InvalidArgumentException('A stock move needs a positive quantity.');
        }

        return DB::transaction(function () use ($productId, $from, $to, $milli, $context) {
            $move = StockMove::create([
                'product_id' => $productId,
                'from_location_id' => $from->id,
                'to_location_id' => $to->id,
                'quantity' => Money::toMajor($milli, 3),
                'unit_cost' => $context['unit_cost'] ?? 0,
                'reference_type' => $context['type'] ?? null,
                'reference_id' => $context['id'] ?? null,
                'reference' => $context['reference'] ?? null,
                'reason' => $context['reason'] ?? null,
                'user_id' => $context['user_id'] ?? auth()->id(),
                'done_at' => $context['done_at'] ?? now(),
            ]);

            $taken = [];
            if ($from->isInternal()) {
                $this->adjustQuant($productId, $from->id, -$milli);
                $taken = $this->lots->take($productId, $from->id, $milli);
            }
            if ($to->isInternal()) {
                $this->adjustQuant($productId, $to->id, $milli);
                $lot = $context['lot'] ?? null;
                if ($lot && ($lot['code'] || $lot['expires_on'])) {
                    $this->lots->put($productId, $to->id, $lot['code'] ?: null, $lot['expires_on'] ?: null, $milli);
                }
                foreach ($lot ? [] : $taken as $t) { // a transfer: the lots go with the goods
                    $this->lots->put($productId, $to->id, $t['code'], $t['expires_on'], $t['milli']);
                }
            }

            return $move;
        });
    }

    public function onHand(int $productId, ?StockLocation $location = null): string
    {
        $location ??= StockLocation::main();

        return (string) (StockQuant::where('product_id', $productId)->where('location_id', $location->id)->value('quantity') ?? '0.000');
    }

    private function adjustQuant(int $productId, int $locationId, int $deltaMilli): void
    {
        $quant = StockQuant::where('product_id', $productId)->where('location_id', $locationId)->lockForUpdate()->first()
            ?? StockQuant::create(['product_id' => $productId, 'location_id' => $locationId, 'quantity' => 0]);

        $quant->quantity = Money::toMajor(Money::fromMajor((string) $quant->quantity, 3) + $deltaMilli, 3);
        $quant->save();
    }
}
