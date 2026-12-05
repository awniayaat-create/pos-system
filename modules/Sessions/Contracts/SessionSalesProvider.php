<?php

namespace Modules\Sessions\Contracts;

use Modules\Sessions\Data\SessionSales;

/**
 * Sessions needs the sales of a session to count the drawer, but must not
 * depend on the Orders module (Orders depends on Sessions). Orders binds its
 * own implementation of this contract.
 */
interface SessionSalesProvider
{
    public function forSession(int $sessionId): SessionSales;
}
