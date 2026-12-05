<?php

namespace Modules\Sessions\Services;

use Modules\Sessions\Contracts\SessionSalesProvider;
use Modules\Sessions\Data\SessionSales;

class NoSales implements SessionSalesProvider
{
    public function forSession(int $sessionId): SessionSales
    {
        return new SessionSales;
    }
}
