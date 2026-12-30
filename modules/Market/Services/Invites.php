<?php

namespace Modules\Market\Services;

use App\Core\Money\Money;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Modules\Market\Models\Account;
use Modules\Market\Models\Coupon;
use Modules\Market\Models\Invite;
use Modules\Market\Models\MarketOrder;
use Modules\Market\Models\Notice;

/**
 * Invite a friend: the friend gets money off their first order, and who invited them gets the same
 * once that order has arrived, so accounts that never order earn nothing.
 */
class Invites
{
    /** Rewards one customer can get in 30 days. */
    private const MOST = 20;

    public function __construct(private AppServices $services, private Notices $notices) {}

    public function on(): bool
    {
        return $this->services->on('invite') && $this->amount() > 0;
    }

    public function amount(): int
    {
        return max(0, (int) Setting::get('market.invite_amount', 2000));
    }

    public function minOrder(): int
    {
        return max(0, (int) Setting::get('market.invite_min_order', 10000));
    }

    public function codeOf(Account $account): string
    {
        while (! $account->invite_code) {
            $code = substr(str_shuffle(str_repeat('ABCDEFGHJKMNPRSTUVWXYZ23456789', 2)), 0, 6);
            if (! Account::where('invite_code', $code)->exists()) {
                $account->update(['invite_code' => $code]);
            }
        }

        return $account->invite_code;
    }

    public function find(?string $code): ?Account
    {
        return filled($code) ? Account::where('invite_code', mb_strtoupper(trim($code)))->where('is_blocked', false)->first() : null;
    }

    /** A new account came with a friend's code. */
    public function welcome(Account $friend, Account $inviter): void
    {
        DB::transaction(function () use ($friend, $inviter) {
            $new = Invite::insertOrIgnore(['inviter_id' => $inviter->id, 'account_id' => $friend->id, 'who' => hash('sha256', $friend->phone), 'created_at' => now(), 'updated_at' => now()]);
            if ($new) {
                Coupon::issueFood($friend, __('A gift from :name', ['name' => $inviter->name]), $this->amount(), $this->minOrder(), 30);
            }
        });
    }

    /** The friend's first order arrived. */
    public function reward(string $uuid): void
    {
        if (! $this->on() || ! ($account = MarketOrder::where('uuid', $uuid)->value('account_id'))) {
            return;
        }
        DB::transaction(function () use ($account) {
            $invite = Invite::where('account_id', $account)->whereNull('rewarded_at')->lockForUpdate()->first();
            $inviter = $invite ? Account::whereKey($invite->inviter_id)->lockForUpdate()->first() : null;
            if (! $inviter || Invite::where('inviter_id', $inviter->id)->where('rewarded_at', '>', now()->subDays(30))->count() >= self::MOST) {
                return;
            }
            $invite->update(['rewarded_at' => now()]);
            $this->notices->speak(function () use ($inviter, $invite) {
                Coupon::issueFood($inviter, __('Thanks for inviting a friend'), $this->amount(), $this->minOrder(), 30);
                Notice::tell($inviter->id, 'invite', __('Your friend ordered: here is your reward'), __(':amount off your next order. The code is in your cart.', ['amount' => Money::format($this->amount())]), null, "invite:$invite->id");
            });
        });
    }

    public function toApp(Account $account): array
    {
        $mine = Invite::where('inviter_id', $account->id);

        return [
            'code' => $this->codeOf($account), 'amount' => $this->amount(), 'min_order' => $this->minOrder(),
            'friends' => (clone $mine)->count(), 'rewarded' => (clone $mine)->whereNotNull('rewarded_at')->count(),
        ];
    }
}
