<?php

namespace Modules\Market\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Market\Models\Account;
use Modules\Market\Models\Coupon;
use Modules\Market\Services\AppServices;
use Modules\Market\Support\MarketRejected;

/** Enough points become a free delivery code. */
class RedeemPoints
{
    public function __construct(private AppServices $services) {}

    /** @throws MarketRejected */
    public function __invoke(Account $account): Coupon
    {
        return DB::transaction(function () use ($account) {
            Account::whereKey($account->id)->lockForUpdate()->first();
            $goal = $this->services->goal();
            if (! $this->services->on('points') || $account->balance() < $goal) {
                throw new MarketRejected('points', __('You do not have enough points yet.'));
            }
            $account->points()->create(['points' => -$goal, 'reason' => 'reward']);

            return Coupon::issue($account, __('Free delivery with your points'), 0, 0, $this->services->codeDays());
        });
    }
}
