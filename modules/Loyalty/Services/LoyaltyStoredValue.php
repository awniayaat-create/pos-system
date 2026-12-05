<?php

namespace Modules\Loyalty\Services;

use Modules\Loyalty\Support\LoyaltyRules;
use Modules\Orders\Contracts\StoredValue;
use Modules\Payments\Enums\PaymentType;

/** Gift cards and points as order payments. */
class LoyaltyStoredValue implements StoredValue
{
    public function __construct(private GiftCards $cards, private PointsLedger $points) {}

    public function problem(PaymentType $type, ?string $reference, int $amount, ?int $customerId): ?string
    {
        if ($type === PaymentType::Voucher) {
            $card = $this->cards->find($reference);

            return $card ? $card->problem($amount) : 'unknown';
        }
        if ($type === PaymentType::Points) {
            $rules = LoyaltyRules::current();
            if (! $rules->enabled) {
                return 'disabled';
            }

            return $customerId && $rules->pointsFor($amount) <= $this->points->balance($customerId) ? null : 'short';
        }

        return null;
    }

    public function spend(PaymentType $type, ?string $reference, int $amount, ?int $customerId, int $orderId, int $userId): void
    {
        if ($type === PaymentType::Voucher && ($card = $this->cards->find($reference))) {
            // An unknown code was flagged on the order; there is no card to charge.
            $this->cards->move($card, -$amount, $amount < 0 ? 'refund' : 'spend', $orderId, $userId);
        }
        if ($type === PaymentType::Points && $customerId) {
            $points = LoyaltyRules::current()->pointsFor($amount);
            $this->points->post($customerId, -$points, $amount < 0 ? 'refund' : 'spend', $orderId, $userId);
        }
    }
}
