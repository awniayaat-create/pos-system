<?php

namespace Modules\Orders\Contracts;

use Modules\Payments\Enums\PaymentType;

/**
 * Payments that spend a stored balance: gift cards (voucher, the reference is the
 * card's code) and loyalty points (points, of the order's customer). The Loyalty
 * module binds the real one; without it such payments are taken as they come.
 */
interface StoredValue
{
    /** Why this payment cannot be covered (unknown, inactive, expired, short), or null when it can. */
    public function problem(PaymentType $type, ?string $reference, int $amount, ?int $customerId): ?string;

    /** Spends the amount (a negative amount gives it back, for refunds). Called inside the order's transaction. */
    public function spend(PaymentType $type, ?string $reference, int $amount, ?int $customerId, int $orderId, int $userId): void;
}
