<?php

namespace Modules\Inventory\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** The average cost of these products changed (a receipt, a production): dishes made of them cost more or less. */
class StockCostsChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    /** @param  list<int>  $productIds */
    public function __construct(public readonly array $productIds) {}
}
