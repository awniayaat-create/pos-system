<?php

namespace Modules\Loyalty\Support;

use App\Core\Money\Money;
use App\Models\Setting;

/** The shop's loyalty settings, in minor units. */
final class LoyaltyRules
{
    public function __construct(
        public readonly bool $enabled,
        public readonly int $earnPer,     // spend this much to earn one point
        public readonly int $pointValue,  // one point pays this much
        public readonly int $minRedeem,   // fewest points spent at once
    ) {}

    public static function current(): self
    {
        return new self(
            (bool) Setting::get('loyalty.enabled', true),
            max(1, Money::fromMajor((string) (Setting::get('loyalty.earn_per', 1000) ?: 1000))),
            max(1, Money::fromMajor((string) (Setting::get('loyalty.point_value', 10) ?: 10))),
            max(0, (int) Setting::get('loyalty.min_redeem', 100)),
        );
    }

    public function pointsEarned(int $amount): int
    {
        $points = intdiv(abs($amount), $this->earnPer);

        return $amount < 0 ? -$points : $points;
    }

    /** Points needed to pay an amount (rounded up, so the shop never gives more than the points are worth). */
    public function pointsFor(int $amount): int
    {
        $points = intdiv(abs($amount) + $this->pointValue - 1, $this->pointValue);

        return $amount < 0 ? -$points : $points;
    }

    public function toPos(): array
    {
        return ['enabled' => $this->enabled, 'earn_per' => $this->earnPer, 'point_value' => $this->pointValue, 'min_redeem' => $this->minRedeem];
    }
}
