<?php

namespace Modules\Accounting\Contracts;

/** Posts double entries to the general ledger. Other modules (invoices) write their entries through it. */
interface Ledger
{
    /**
     * Posts a balanced entry once per source (a second call with the same source returns null).
     * Lines name an account by key (cash, sales, tax, receivable…) or code; a negative amount moves to the other side.
     *
     * @param  list<array{account: string, debit?: int, credit?: int, memo?: ?string, partner?: ?string}>  $lines
     */
    public function post(string $date, array $lines, ?string $memo = null, ?string $source = null, int|string|null $sourceId = null, ?int $userId = null): ?int;

    /** The account a payment method posts to: its journal code if it names an account, else by its type. */
    public function accountForPaymentType(string $type, ?string $journalCode = null): string;
}
