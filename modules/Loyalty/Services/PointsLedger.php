<?php

namespace Modules\Loyalty\Services;

use Illuminate\Support\Facades\DB;
use Modules\Loyalty\Models\LoyaltyAccount;
use Modules\Loyalty\Models\LoyaltyMove;

/** Every change of points is a move; the account's balance is updated with it, under a row lock. */
class PointsLedger
{
    public function balance(int $customerId): int
    {
        return (int) LoyaltyAccount::where('customer_id', $customerId)->value('points');
    }

    /** @return array<int, int> customer id => points, for customers that have any */
    public function balances(): array
    {
        return LoyaltyAccount::where('points', '!=', 0)->pluck('points', 'customer_id')->map(fn ($p) => (int) $p)->all();
    }

    public function post(int $customerId, int $points, string $reason, ?int $orderId = null, ?int $userId = null, ?string $note = null): LoyaltyMove
    {
        return DB::transaction(function () use ($customerId, $points, $reason, $orderId, $userId, $note) {
            $account = LoyaltyAccount::where('customer_id', $customerId)->lockForUpdate()->first()
                ?? LoyaltyAccount::create(['customer_id' => $customerId]);
            $account->points += $points;
            if ($reason === 'earn' || $reason === 'unearn') {
                $account->earned_total += $points;
            }
            $account->save();

            return LoyaltyMove::create([
                'customer_id' => $customerId, 'pos_order_id' => $orderId, 'points' => $points,
                'reason' => $reason, 'note' => $note, 'user_id' => $userId,
            ]);
        });
    }
}
