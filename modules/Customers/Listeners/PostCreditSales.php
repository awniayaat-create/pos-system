<?php

namespace Modules\Customers\Listeners;

use Modules\Customers\Models\LedgerEntry;
use Modules\Customers\Services\CustomerLedger;
use Modules\Orders\Events\OrderPaid;
use Modules\Payments\Contracts\PaymentMethods;
use Modules\Payments\Enums\PaymentType;

/** What was paid "on account" goes onto the customer's account (a refund on account takes it off). */
class PostCreditSales
{
    public function __construct(private CustomerLedger $ledger, private PaymentMethods $methods) {}

    public function handle(OrderPaid $event): void
    {
        $order = $event->order;
        if (! $order->customerId || LedgerEntry::where('pos_order_id', $order->id)->exists()) {
            return;
        }

        $methods = $this->methods->all();
        $credit = 0;
        foreach ($order->payments as $payment) {
            if (($methods[$payment['method_id']] ?? null)?->type === PaymentType::Credit) {
                $credit += $payment['amount'];
            }
        }
        if ($credit === 0) {
            return;
        }

        $this->ledger->post($order->customerId, $order->isRefund ? 'refund' : 'sale', $credit, [
            'order_id' => $order->id, 'reference' => $order->number, 'session_id' => $order->sessionId,
            'user_id' => $order->userId, 'at' => $order->orderedAt,
        ]);
    }
}
