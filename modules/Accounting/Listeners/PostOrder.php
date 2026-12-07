<?php

namespace Modules\Accounting\Listeners;

use App\Core\Money\Money;
use Modules\Accounting\Contracts\Ledger;
use Modules\Customers\Contracts\CustomerDirectory;
use Modules\Orders\Events\OrderPaid;
use Modules\Payments\Contracts\PaymentMethods;

/**
 * A paid order (or refund) as a journal entry:
 * Dr each payment's account, Cr sales (net of discounts), tax, service charge, tips owed to staff;
 * Dr cost of goods sold, Cr inventory at the line's cost. Cash rounding goes to rounding differences.
 */
class PostOrder
{
    public function __construct(private Ledger $ledger, private PaymentMethods $methods, private CustomerDirectory $customers) {}

    public function handle(OrderPaid $event): void
    {
        $o = $event->order;
        $methods = $this->methods->all();
        $partner = $o->customerId ? ($this->customers->findMany([$o->customerId])[$o->customerId]->name ?? null) : null;

        $lines = [];
        $received = 0;
        foreach ($o->payments as $p) {
            $m = $methods[$p['method_id']] ?? null;
            $lines[] = ['account' => $this->ledger->accountForPaymentType($m?->type->value ?? 'cash', $m?->journalCode), 'debit' => (int) $p['amount'], 'memo' => $m?->name, 'partner' => $partner];
            $received += (int) $p['amount'];
        }
        $sales = array_sum(array_map(fn ($l) => (int) $l['subtotal'], $o->lines));
        $tax = array_sum(array_map(fn ($l) => (int) $l['tax'], $o->lines));
        $cost = array_sum(array_map(fn ($l) => Money::divRound((int) $l['unit_cost'] * Money::fromMajor((string) $l['quantity'], 3), 1000), $o->lines));

        $lines[] = ['account' => 'sales', 'credit' => $sales];
        $lines[] = ['account' => 'tax', 'credit' => $tax];
        $lines[] = ['account' => 'service', 'credit' => $o->serviceCharge];
        $lines[] = ['account' => 'tips', 'credit' => $o->tip];
        $lines[] = ['account' => 'rounding', 'credit' => $received - $sales - $tax - $o->serviceCharge - $o->tip];
        $lines[] = ['account' => 'cogs', 'debit' => $cost];
        $lines[] = ['account' => 'inventory', 'credit' => $cost];

        $date = $o->orderedAt->setTimezone(config('pos.timezone', 'UTC'))->toDateString();
        try {
            $this->ledger->post($date, $lines, ($o->isRefund ? __('Refund').' ' : __('Sale').' ').$o->number, 'pos_order', $o->id, $o->userId);
        } catch (\Throwable $e) {
            report($e); // a sale is never lost over its journal entry; the accountant adds it by hand
        }
    }
}
