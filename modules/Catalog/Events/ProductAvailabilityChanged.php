<?php

namespace Modules\Catalog\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** A product was marked sold out ("86") or back in: channels push it to delivery apps. */
class ProductAvailabilityChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly int $productId, public readonly bool $available) {}
}
