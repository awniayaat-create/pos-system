<?php

namespace Modules\Invoices\Actions;

use App\Core\Audit\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Contracts\Ledger;
use Modules\Customers\Contracts\CustomerDirectory;
use Modules\Customers\Contracts\CustomerStatements;
use Modules\Invoices\Models\SalesDocument;
use Modules\Payments\Contracts\PaymentMethods;

/** Money received against a posted invoice: Dr the method's account / Cr customers; the customer owes less. */
class RecordInvoicePayment
{
    public function __construct(private Ledger $ledger, private PaymentMethods $methods, private CustomerStatements $accounts, private CustomerDirectory $customers) {}

    public function __invoke(SalesDocument $invoice, int $amount, int $methodId, ?string $reference, string $date, int $userId): SalesDocument
    {
        $method = $this->methods->find($methodId);
        if (! $method || $method->type->value === 'credit') {
            throw ValidationException::withMessages(['payment_method_id' => __('Choose how the customer pays.')]);
        }

        return DB::transaction(function () use ($invoice, $amount, $method, $reference, $date, $userId) {
            $invoice = SalesDocument::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if ($invoice->status !== 'posted' || $amount <= 0 || $amount > $invoice->balance()) {
                throw ValidationException::withMessages(['amount' => __('Pay between 1 and what is left on the invoice.')]);
            }
            $payment = $invoice->payments()->create(['amount' => $amount, 'payment_method_id' => $method->id, 'paid_on' => $date, 'reference' => $reference, 'user_id' => $userId]);
            $partner = $this->customers->findMany([$invoice->customer_id])[$invoice->customer_id]->name ?? null;
            $this->ledger->post($date, [
                ['account' => $this->ledger->accountForPaymentType($method->type->value, $method->journalCode), 'debit' => $amount, 'memo' => $method->name, 'partner' => $partner],
                ['account' => 'receivable', 'credit' => $amount, 'partner' => $partner],
            ], __('Invoice payment').' '.$invoice->number, 'invoice_payment', $payment->id, $userId);
            $this->accounts->charge($invoice->customer_id, 'payment', -$amount, $invoice->number, $userId);

            $invoice->paid += $amount;
            $invoice->status = $invoice->balance() === 0 ? 'paid' : 'posted';
            $invoice->save();
            Audit::log('invoice.paid', $invoice, ['amount' => $amount], $userId);

            return $invoice;
        });
    }
}
