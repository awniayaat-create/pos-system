<?php

namespace Modules\Purchasing\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** A supplier bill was written: goods received (into stock) or a bill typed in by hand (a cost). */
class SupplierBillRecorded implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $billId,
        public readonly string $number,
        public readonly int $supplierId,
        public readonly int $total,
        public readonly string $date,
        public readonly bool $forGoods,
        public readonly ?int $userId = null,
    ) {}
}
