<?php

namespace Modules\Channels\Support;

use RuntimeException;

/** An order a channel sent that we cannot take (unknown or sold out items, a closed channel…). */
class ChannelOrderRejected extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message, public readonly array $details = [], public readonly int $status = 422)
    {
        parent::__construct($message);
    }
}
