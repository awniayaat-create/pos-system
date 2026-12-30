<?php

namespace Modules\Orders\Contracts;

/**
 * Prices promised to the customer before the sale reached a register, such as
 * a delivery order's (its fee depends on the distance). Selling at them is not
 * a cashier changing a price. The Channels module answers.
 */
interface AgreedPrices
{
    /** @return array<int, list<int>> unit prices by product id for the order that will carry this uuid */
    public function forOrder(string $uuid): array;

    /** @return array<int, list<int>> money off each line by product id, promised with that order */
    public function discountsForOrder(string $uuid): array;
}
