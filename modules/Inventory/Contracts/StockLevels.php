<?php

namespace Modules\Inventory\Contracts;

/** Quantities on hand, as other modules (branch sync) read them. */
interface StockLevels
{
    /** @return array<int, string> quantity on hand in all internal locations, by product id */
    public function onHand(): array;
}
