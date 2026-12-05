<?php

namespace Modules\Inventory\Services;

use Modules\Inventory\Contracts\StockComponents;

class NoStockComponents implements StockComponents
{
    public function componentsFor(int $productId): ?array
    {
        return null;
    }
}
