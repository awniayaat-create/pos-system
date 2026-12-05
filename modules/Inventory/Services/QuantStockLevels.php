<?php

namespace Modules\Inventory\Services;

use Modules\Inventory\Contracts\StockLevels;
use Modules\Inventory\Models\StockLocation;
use Modules\Inventory\Models\StockQuant;

class QuantStockLevels implements StockLevels
{
    public function onHand(): array
    {
        return StockQuant::query()
            ->whereIn('location_id', StockLocation::where('type', 'internal')->select('id'))
            ->selectRaw('product_id, SUM(quantity) as quantity')
            ->groupBy('product_id')
            ->pluck('quantity', 'product_id')
            ->map(fn ($q) => number_format((float) $q, 3, '.', ''))
            ->all();
    }
}
