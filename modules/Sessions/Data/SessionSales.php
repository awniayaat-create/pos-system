<?php

namespace Modules\Sessions\Data;

/**
 * What was sold in a session, as reported by whoever records sales (the
 * Orders module). Amounts in minor units; refunds are negative.
 */
final class SessionSales
{
    /**
     * @param  array<int, int>  $payments  payment method id => total received
     * @param  list<array{id: int|null, name: string, base: int, amount: int}>  $taxes
     */
    public function __construct(
        public readonly int $ordersCount = 0,
        public readonly int $refundsCount = 0,
        public readonly int $salesTotal = 0,
        public readonly int $refundsTotal = 0,
        public readonly int $taxTotal = 0,
        public readonly int $discountTotal = 0,
        public readonly array $payments = [],
        public readonly array $taxes = [],
        public readonly int $pendingOrders = 0,
        public readonly array $foreign = [], // payment method id => banknotes received in its currency (minor units)
    ) {}

    public function total(): int
    {
        return $this->salesTotal + $this->refundsTotal;
    }

    public function toArray(): array
    {
        return [
            'orders_count' => $this->ordersCount,
            'refunds_count' => $this->refundsCount,
            'sales_total' => $this->salesTotal,
            'refunds_total' => $this->refundsTotal,
            'total' => $this->total(),
            'tax_total' => $this->taxTotal,
            'discount_total' => $this->discountTotal,
            'payments' => $this->payments,
            'taxes' => $this->taxes,
        ];
    }
}
