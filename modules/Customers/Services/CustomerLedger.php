<?php

namespace Modules\Customers\Services;

use Illuminate\Support\Facades\DB;
use Modules\Customers\Models\Customer;
use Modules\Customers\Models\LedgerEntry;

/**
 * Writes to a customer's account. The balance on the customer row is a
 * cache of the ledger, updated in the same transaction under a row lock.
 */
class CustomerLedger
{
    /**
     * @param  int  $amount  + the customer owes more, − the customer owes less
     * @param  array{order_id?: ?int, reference?: ?string, session_id?: ?int, method_id?: ?int, client_uuid?: ?string, user_id?: ?int, note?: ?string, at?: mixed}  $meta
     */
    public function post(int $customerId, string $type, int $amount, array $meta = []): LedgerEntry
    {
        return DB::transaction(function () use ($customerId, $type, $amount, $meta) {
            $customer = Customer::withTrashed()->whereKey($customerId)->lockForUpdate()->firstOrFail();
            $customer->balance += $amount;
            $customer->save();

            return LedgerEntry::create([
                'customer_id' => $customer->id,
                'type' => $type,
                'amount' => $amount,
                'balance_after' => $customer->balance,
                'pos_order_id' => $meta['order_id'] ?? null,
                'reference' => $meta['reference'] ?? null,
                'pos_session_id' => $meta['session_id'] ?? null,
                'payment_method_id' => $meta['method_id'] ?? null,
                'client_uuid' => $meta['client_uuid'] ?? null,
                'user_id' => $meta['user_id'] ?? null,
                'note' => $meta['note'] ?? null,
                'created_at' => $meta['at'] ?? now(),
            ]);
        });
    }

    /** The balance recomputed from the ledger (for checks). */
    public function recomputed(int $customerId): int
    {
        return (int) LedgerEntry::where('customer_id', $customerId)->sum('amount');
    }
}
