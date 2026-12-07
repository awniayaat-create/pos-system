<?php

namespace Modules\Customers\Actions;

use App\Core\Audit\Audit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Customers\Events\CustomerPaid;
use Modules\Customers\Models\Customer;
use Modules\Customers\Models\LedgerEntry;
use Modules\Customers\Services\CustomerLedger;
use Modules\Payments\Contracts\PaymentMethods;
use Modules\Payments\Enums\PaymentType;
use Modules\Sessions\Contracts\PosSessions;

/**
 * A customer pays off what they owe. At the register the money goes into
 * the session (cash into the drawer); in the back office there is no session.
 * Idempotent on client_uuid, so a screen can safely send it twice.
 */
class ReceivePayment
{
    public function __construct(private CustomerLedger $ledger, private PaymentMethods $methods, private PosSessions $sessions) {}

    public function __invoke(Customer $customer, User $user, int $amount, int $methodId, ?int $sessionId = null, ?string $clientUuid = null, ?string $note = null): LedgerEntry
    {
        if ($clientUuid && ($done = LedgerEntry::where('client_uuid', $clientUuid)->first())) {
            return $done;
        }
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => __('Enter an amount above zero.')]);
        }
        $method = $this->methods->find($methodId);
        if (! $method || $method->type === PaymentType::Credit) {
            throw ValidationException::withMessages(['method_id' => __('Choose how the customer pays.')]);
        }
        if ($sessionId !== null && ! $this->sessions->session($sessionId)?->isOpen()) {
            throw ValidationException::withMessages(['session_id' => __('The session is closed.')]);
        }

        return DB::transaction(function () use ($customer, $user, $amount, $method, $sessionId, $clientUuid, $note) {
            $entry = $this->ledger->post($customer->id, 'payment', -$amount, [
                'session_id' => $sessionId, 'method_id' => $method->id, 'client_uuid' => $clientUuid,
                'user_id' => $user->id, 'note' => $note, 'reference' => $method->name,
            ]);
            if ($sessionId !== null && $method->type->countsInDrawer()) {
                $this->sessions->addCashMove($sessionId, 'in', $amount, __('Debt payment').': '.$customer->name, $user->id);
            }
            Audit::log('customer.payment', $customer, ['amount' => $amount, 'method' => $method->name, 'session_id' => $sessionId], $user->id);
            CustomerPaid::dispatch($customer->id, $amount, $entry->id, $method->id);

            return $entry;
        });
    }
}
