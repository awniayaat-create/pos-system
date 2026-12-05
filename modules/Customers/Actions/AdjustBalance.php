<?php

namespace Modules\Customers\Actions;

use App\Core\Audit\Audit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Customers\Models\Customer;
use Modules\Customers\Models\LedgerEntry;
use Modules\Customers\Services\CustomerLedger;

/** A manual correction of what a customer owes (old debts, write-offs). Always with a note, always audited. */
class AdjustBalance
{
    public function __construct(private CustomerLedger $ledger) {}

    public function __invoke(Customer $customer, User $user, int $amount, string $note): LedgerEntry
    {
        return DB::transaction(function () use ($customer, $user, $amount, $note) {
            $entry = $this->ledger->post($customer->id, 'adjustment', $amount, ['user_id' => $user->id, 'note' => $note]);
            Audit::log('customer.adjusted', $customer, ['amount' => $amount, 'note' => $note], $user->id);

            return $entry;
        });
    }
}
