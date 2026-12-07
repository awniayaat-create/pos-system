<?php

namespace Modules\Orders\Data;

use Carbon\CarbonImmutable;

/** A recorded order as other modules (inventory, customers, loyalty, reports) see it. */
final class OrderData
{
    /**
     * @param  list<array{id: int, product_id: int, quantity: string, unit_cost: int, total: int, subtotal: int, name: string, serials: list<string>, gross: int, discount: int, tax: int}>  $lines
     * @param  list<array{method_id: int, amount: int}>  $payments
     */
    public function __construct(
        public readonly int $id,
        public readonly string $number,
        public readonly int $sessionId,
        public readonly int $configId,
        public readonly int $userId,
        public readonly ?int $customerId,
        public readonly bool $isRefund,
        public readonly int $total,
        public readonly array $lines,
        public readonly array $payments,
        public readonly CarbonImmutable $orderedAt,
        public readonly ?string $clientUuid = null,
        public readonly ?string $channel = null,
        // Service charge (part of the total) and tip (paid on top, the staff's).
        public readonly int $serviceCharge = 0,
        public readonly int $tip = 0,
        public readonly ?string $orderType = null,
    ) {}
}
