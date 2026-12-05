<?php

namespace Modules\Sessions\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Modules\Sessions\Data\SessionData;

class SessionOpened implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly SessionData $session) {}
}
