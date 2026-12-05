<?php

namespace Modules\Orders\Contracts;

/** A paid order as a receipt, for the digital receipt link sent to the customer. */
interface OrderReceipts
{
    /** @return array|null the order's lines, totals and payments, by the cashier screen's uuid (unguessable) */
    public function byUuid(string $uuid): ?array;
}
