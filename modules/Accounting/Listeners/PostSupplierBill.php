<?php

namespace Modules\Accounting\Listeners;

use Modules\Accounting\Contracts\Ledger;
use Modules\Inventory\Contracts\StockOperations;
use Modules\Purchasing\Events\SupplierBillRecorded;
use Modules\Purchasing\Events\SupplierPaid;

/** Supplier bills: Dr inventory (goods) or supplies (a bill typed in), Cr suppliers; payments: Dr suppliers, Cr cash or bank. */
class PostSupplierBill
{
    public function __construct(private Ledger $ledger, private StockOperations $stock) {}

    public function handle(SupplierBillRecorded|SupplierPaid $event): void
    {
        $partner = collect($this->stock->suppliers())->firstWhere('id', $event->supplierId)['name'] ?? null;
        if ($event instanceof SupplierBillRecorded) {
            $this->ledger->post($event->date, [
                ['account' => $event->forGoods ? 'inventory' : 'supplies', 'debit' => $event->total, 'partner' => $partner],
                ['account' => 'payables', 'credit' => $event->total, 'partner' => $partner],
            ], __('Supplier bill').' '.$event->number, 'supplier_bill', $event->billId, $event->userId);

            return;
        }
        $this->ledger->post($event->date, [
            ['account' => 'payables', 'debit' => $event->amount, 'partner' => $partner],
            ['account' => $this->ledger->accountForPaymentType($event->method === 'cash' ? 'cash' : ($event->method === 'bank' ? 'bank' : 'transfer')), 'credit' => $event->amount, 'partner' => $partner],
        ], __('Supplier payment').' '.$event->billNumber, 'supplier_payment', $event->paymentId, $event->userId);
    }
}
