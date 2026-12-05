<?php

namespace Modules\Sessions\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Modules\Sessions\Data\SessionData;

class SessionClosed implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    /** @param  array<string, mixed>  $summary  the Z report */
    public function __construct(public readonly SessionData $session, public readonly array $summary) {}
}
