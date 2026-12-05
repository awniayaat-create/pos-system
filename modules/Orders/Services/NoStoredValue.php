<?php

namespace Modules\Orders\Services;

use Modules\Orders\Contracts\StoredValue;
use Modules\Payments\Enums\PaymentType;

/** Without the Loyalty module: paper vouchers, nothing to check or spend. */
class NoStoredValue implements StoredValue
{
    public function problem(PaymentType $type, ?string $reference, int $amount, ?int $customerId): ?string
    {
        return null;
    }

    public function spend(PaymentType $type, ?string $reference, int $amount, ?int $customerId, int $orderId, int $userId): void {}
}
