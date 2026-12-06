<?php

namespace App\Core\Subscription;

use App\Models\Setting;
use Illuminate\Support\Carbon;

/**
 * This copy's subscription. States:
 *   off      checks are switched off (config subscription.enabled)
 *   trial    a new copy, before the trial days run out
 *   active   a valid code covers today
 *   grace    the code (or the trial) ended less than grace_days ago: warnings, still selling
 *   expired  past the grace days: selling stops, the back office leads to the renewal page;
 *            sales already made on the tills still sync
 */
class Subscription
{
    /** @return array{state: string, until: ?string, days_left: ?int, shop: ?string, plan: ?string, registers: ?int, id: ?string} */
    public function status(): array
    {
        if (! config('subscription.enabled')) {
            return ['state' => 'off', 'until' => null, 'days_left' => null, 'shop' => null, 'plan' => null, 'registers' => null, 'id' => null];
        }

        $today = now(config('pos.timezone'))->startOfDay();
        $code = SubscriptionCode::verify(Setting::get('subscription.code'), config('subscription.public_key'));
        if ($code) {
            $until = Carbon::parse($code['until'], config('pos.timezone'))->startOfDay();
            $base = ['shop' => $code['shop'], 'plan' => $code['plan'] ?? null, 'registers' => isset($code['registers']) ? (int) $code['registers'] : null, 'id' => $code['id'] ?? null];
        } else {
            $started = Setting::get('subscription.trial_started');
            if (! $started) {
                $started = $today->toDateString();
                Setting::put('subscription.trial_started', $started);
            }
            $until = Carbon::parse($started, config('pos.timezone'))->startOfDay()->addDays(max(0, config('subscription.trial_days') - 1));
            $base = ['shop' => null, 'plan' => 'trial', 'registers' => null, 'id' => null];
        }

        $daysLeft = (int) $today->diffInDays($until, false);
        $state = match (true) {
            $daysLeft >= 0 => $code ? 'active' : 'trial',
            -$daysLeft <= config('subscription.grace_days') => 'grace',
            default => 'expired',
        };

        return ['state' => $state, 'until' => $until->toDateString(), 'days_left' => $daysLeft] + $base;
    }

    public function canSell(): bool
    {
        return $this->status()['state'] !== 'expired';
    }

    /** Takes a new code. @return ?array the code's payload, or null when it is not genuine */
    public function apply(string $code): ?array
    {
        $payload = SubscriptionCode::verify($code, config('subscription.public_key'));
        if ($payload) {
            Setting::put('subscription.code', trim($code));
        }

        return $payload;
    }
}
