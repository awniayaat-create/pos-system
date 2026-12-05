<?php

namespace Modules\Loyalty\Listeners;

use Modules\Loyalty\Models\LoyaltyMove;
use Modules\Loyalty\Services\PointsLedger;
use Modules\Loyalty\Support\LoyaltyRules;
use Modules\Orders\Events\OrderPaid;
use Modules\Payments\Contracts\PaymentMethods;
use Modules\Payments\Enums\PaymentType;

/**
 * A customer's sale earns points on what was paid with money (not with points or
 * gift cards); a refund takes back the points of what it returns.
 */
class EarnPoints
{
    public function __construct(private PointsLedger $ledger, private PaymentMethods $methods) {}

    public function handle(OrderPaid $event): void
    {
        $order = $event->order;
        $rules = LoyaltyRules::current();
        if (! $order->customerId || ! $rules->enabled) {
            return;
        }
        if (LoyaltyMove::where('pos_order_id', $order->id)->whereIn('reason', ['earn', 'unearn'])->exists()) {
            return;
        }

        $methods = $this->methods->all();
        $eligible = $order->total;
        foreach ($order->payments as $payment) {
            $type = ($methods[$payment['method_id']] ?? null)?->type;
            if ($type === PaymentType::Voucher || $type === PaymentType::Points) {
                $eligible -= $payment['amount'];
            }
        }
        $points = $rules->pointsEarned($eligible);
        if ($points !== 0) {
            $this->ledger->post($order->customerId, $points, $points > 0 ? 'earn' : 'unearn', $order->id, $order->userId, $order->number);
        }
    }
}
