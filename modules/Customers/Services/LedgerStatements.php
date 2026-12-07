<?php

namespace Modules\Customers\Services;

use Modules\Customers\Contracts\CustomerStatements;
use Modules\Customers\Models\Customer;
use Modules\Customers\Models\LedgerEntry;

class LedgerStatements implements CustomerStatements
{
    public function __construct(private CustomerLedger $ledger) {}

    public function debtors(): array
    {
        return Customer::where('is_active', true)->where('balance', '>', 0)->orderByDesc('balance')->get()->map->toData()->all();
    }

    public function entries(int $customerId, int $limit = 30): array
    {
        return LedgerEntry::where('customer_id', $customerId)->orderByDesc('id')->limit($limit)->get()
            ->map(fn (LedgerEntry $e) => [
                'at' => $e->created_at->toIso8601String(), 'type' => $e->type, 'amount' => (int) $e->amount,
                'balance_after' => (int) $e->balance_after, 'reference' => $e->reference, 'note' => $e->note,
            ])->all();
    }

    public function charge(int $customerId, string $type, int $amount, string $reference, ?int $userId = null): void
    {
        $this->ledger->post($customerId, $type, $amount, ['reference' => mb_substr($reference, 0, 64), 'user_id' => $userId]);
    }
}
