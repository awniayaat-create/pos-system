<?php

namespace Modules\Inventory\Actions;

use App\Core\Money\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Inventory\Models\StockCount;
use Modules\Inventory\Models\StockCountLine;
use Modules\Inventory\Models\StockQuant;

/** One scan in a count: adds to (or sets) the product's counted quantity, adding the product to the count if new. */
class ScanCount
{
    /** @return array{product_id: int, expected: string, counted: string} */
    public function __invoke(StockCount $count, int $productId, string $quantity, string $mode): array
    {
        if ($count->state !== 'draft') {
            throw ValidationException::withMessages(['count' => __('This count is closed.')]);
        }

        return DB::transaction(function () use ($count, $productId, $quantity, $mode) {
            $line = StockCountLine::where('stock_count_id', $count->id)->where('product_id', $productId)->lockForUpdate()->first()
                ?? $count->lines()->create(['product_id' => $productId, 'expected' => (string) (StockQuant::where('location_id', $count->location_id)->where('product_id', $productId)->value('quantity') ?? '0')]);
            $milli = Money::fromMajor($quantity, 3) + ($mode === 'add' ? Money::fromMajor((string) ($line->counted ?? '0'), 3) : 0);
            $line->update(['counted' => Money::toMajor($milli, 3)]);

            return ['product_id' => $productId, 'expected' => (string) (float) $line->expected, 'counted' => (string) (float) $line->counted];
        });
    }
}
