<?php

namespace Modules\Inventory\Actions;

use App\Core\Audit\Audit;
use App\Core\Money\Money;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Inventory\Models\StockCount;
use Modules\Inventory\Models\StockLocation;
use Modules\Inventory\Services\StockLedger;

/**
 * Applies a count: for each counted line, the difference with what was
 * expected when counting started is moved to or from "Inventory adjustment".
 * Sales made while counting already moved their stock, so they are not lost.
 */
class ValidateCount
{
    public function __construct(private StockLedger $ledger, private ProductCatalog $catalog) {}

    /** @return array{lines: int, value: int} lines changed and the value of the difference */
    public function __invoke(StockCount $count, User $user): array
    {
        return DB::transaction(function () use ($count, $user) {
            $count = StockCount::whereKey($count->id)->lockForUpdate()->with(['lines', 'location'])->firstOrFail();
            if ($count->state !== 'draft') {
                throw ValidationException::withMessages(['state' => __('This count is already done.')]);
            }

            $adjustment = StockLocation::ofType('adjustment');
            $products = $this->catalog->findMany($count->lines->pluck('product_id')->all());
            $changed = 0;
            $value = 0;
            foreach ($count->lines as $line) {
                if ($line->counted === null) {
                    continue; // not counted: left alone
                }
                $diff = Money::fromMajor((string) $line->counted, 3) - Money::fromMajor((string) $line->expected, 3);
                if ($diff === 0) {
                    continue;
                }
                $cost = $products[$line->product_id]?->cost ?? 0;
                $this->ledger->move($line->product_id, $diff > 0 ? $adjustment : $count->location, $diff > 0 ? $count->location : $adjustment, Money::toMajor(abs($diff), 3), [
                    'type' => 'count', 'id' => $count->id, 'reference' => $count->number, 'unit_cost' => $cost, 'user_id' => $user->id,
                ]);
                $changed++;
                $value += Money::divRound($diff * $cost, 1000);
            }

            $count->update(['state' => 'done', 'validated_by' => $user->id, 'done_at' => now()]);
            Audit::log('stock.count_validated', $count, ['lines' => $changed, 'value' => $value], $user->id);

            return ['lines' => $changed, 'value' => $value];
        });
    }
}
