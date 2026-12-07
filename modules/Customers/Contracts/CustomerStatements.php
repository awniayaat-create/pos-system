<?php

namespace Modules\Customers\Contracts;

use Modules\Customers\Data\CustomerData;

/** What customers owe, for reminders and statements (WhatsApp, installments). */
interface CustomerStatements
{
    /** @return list<CustomerData> active customers who owe something, largest debt first */
    public function debtors(): array;

    /**
     * The customer's latest ledger entries, newest first.
     *
     * @return list<array{at: string, type: string, amount: int, balance_after: int, reference: ?string, note: ?string}>
     */
    public function entries(int $customerId, int $limit = 30): array;

    /** Writes to the customer's account from another module: + an invoice they owe, − a payment against it. */
    public function charge(int $customerId, string $type, int $amount, string $reference, ?int $userId = null): void;
}
