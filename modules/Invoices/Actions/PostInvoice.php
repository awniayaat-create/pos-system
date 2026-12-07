<?php

namespace Modules\Invoices\Actions;

use App\Core\Audit\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Contracts\Ledger;
use Modules\Customers\Contracts\CustomerDirectory;
use Modules\Customers\Contracts\CustomerStatements;
use Modules\Inventory\Contracts\StockOperations;
use Modules\Invoices\Models\SalesDocument;

/**
 * Posting an invoice: it gets its number, the goods leave stock, the customer owes the total,
 * and the journal has Dr customers / Cr sales and tax, Dr cost of goods sold / Cr inventory.
 */
class PostInvoice
{
    public function __construct(private StockOperations $stock, private Ledger $ledger, private CustomerStatements $accounts, private CustomerDirectory $customers) {}

    public function __invoke(SalesDocument $invoice, int $userId): SalesDocument
    {
        if ($invoice->isQuote() || $invoice->status !== 'draft' || $invoice->total <= 0) {
            throw ValidationException::withMessages(['status' => __('Only a draft invoice with a total can be posted.')]);
        }

        return DB::transaction(function () use ($invoice, $userId) {
            $invoice = SalesDocument::whereKey($invoice->id)->lockForUpdate()->with('lines')->firstOrFail();
            $invoice->number = SaveDocument::nextNumber('invoice');
            $cost = $this->stock->deliver(
                $invoice->lines->whereNotNull('product_id')->map(fn ($l) => ['product_id' => $l->product_id, 'quantity' => (string) $l->quantity])->values()->all(),
                null, ['type' => 'invoice', 'id' => $invoice->id, 'reference' => $invoice->number], $userId,
            );
            $partner = $this->customers->findMany([$invoice->customer_id])[$invoice->customer_id]->name ?? null;
            $this->ledger->post($invoice->issue_date, [
                ['account' => 'receivable', 'debit' => $invoice->total, 'partner' => $partner],
                ['account' => 'sales', 'credit' => $invoice->subtotal],
                ['account' => 'tax', 'credit' => $invoice->tax],
                ['account' => 'cogs', 'debit' => $cost],
                ['account' => 'inventory', 'credit' => $cost],
            ], __('Invoice').' '.$invoice->number, 'invoice', $invoice->id, $userId);
            $this->accounts->charge($invoice->customer_id, 'invoice', $invoice->total, $invoice->number, $userId);

            $invoice->fill(['status' => 'posted', 'cost' => $cost, 'posted_at' => now()])->save();
            Audit::log('invoice.posted', $invoice, ['number' => $invoice->number, 'total' => $invoice->total], $userId);

            return $invoice;
        });
    }
}
