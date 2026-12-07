<?php

namespace Modules\Accounting\Listeners;

use Modules\Accounting\Contracts\Ledger;
use Modules\Customers\Contracts\CustomerDirectory;
use Modules\Customers\Events\CustomerPaid;
use Modules\Payments\Contracts\PaymentMethods;

/** A customer paying off their debt: Dr cash (or the method's account), Cr customers. */
class PostCustomerPayment
{
    public function __construct(private Ledger $ledger, private PaymentMethods $methods, private CustomerDirectory $customers) {}

    public function handle(CustomerPaid $event): void
    {
        $m = $event->methodId ? $this->methods->find($event->methodId) : null;
        $partner = $this->customers->findMany([$event->customerId])[$event->customerId]->name ?? null;
        $this->ledger->post(now(config('pos.timezone', 'UTC'))->toDateString(), [
            ['account' => $this->ledger->accountForPaymentType($m?->type->value ?? 'cash', $m?->journalCode), 'debit' => $event->amount, 'partner' => $partner],
            ['account' => 'receivable', 'credit' => $event->amount, 'partner' => $partner],
        ], __('Customer payment'), 'customer_payment', $event->entryId);
    }
}
