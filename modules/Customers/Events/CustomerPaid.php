<?php

namespace Modules\Customers\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** A customer paid off part of what they owe (installments are settled from it). */
class CustomerPaid implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly int $customerId, public readonly int $amount, public readonly int $entryId, public readonly ?int $methodId = null) {}
}
