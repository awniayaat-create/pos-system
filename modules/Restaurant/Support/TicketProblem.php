<?php

namespace Modules\Restaurant\Support;

use RuntimeException;

/** A ticket change that cannot be made: someone else changed it, it is closed, or it needs a manager. */
class TicketProblem extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message, public readonly int $status = 422, public readonly ?array $ticket = null)
    {
        parent::__construct($message);
    }
}
