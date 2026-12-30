<?php

namespace Modules\Market\Support;

use RuntimeException;

/** Why the app's order cannot be taken, with a reason the app can act on. */
class MarketRejected extends RuntimeException
{
    /** @param  array<string, mixed>  $details */
    public function __construct(public readonly string $reason, string $message, public readonly array $details = [], public readonly int $status = 422)
    {
        parent::__construct($message);
    }
}
