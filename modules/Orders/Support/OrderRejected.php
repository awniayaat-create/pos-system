<?php

namespace Modules\Orders\Support;

use RuntimeException;

/** The order cannot be recorded; `reason` is a stable code the cashier screen can show. */
class OrderRejected extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
