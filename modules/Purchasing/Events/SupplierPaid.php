<?php

namespace Modules\Purchasing\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** Part of a supplier bill was paid (method: cash | bank | wallet). */
class SupplierPaid implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $paymentId,
        public readonly string $billNumber,
        public readonly int $supplierId,
        public readonly int $amount,
        public readonly string $method,
        public readonly string $date,
        public readonly ?int $userId = null,
    ) {}
}
