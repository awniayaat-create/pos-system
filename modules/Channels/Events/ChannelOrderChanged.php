<?php

namespace Modules\Channels\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** A delivery or phone order was placed or moved on (accepted, ready, out, delivered, cancelled, paid). */
class ChannelOrderChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly string $uuid, public readonly string $state, public readonly string $channel) {}
}
