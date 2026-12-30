<?php

namespace Modules\Market\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Market\Models\Account;
use Modules\Market\Models\Coupon;
use Modules\Market\Models\Prize;
use Modules\Market\Models\Spin;
use Modules\Market\Services\AppServices;
use Modules\Market\Support\MarketRejected;

/** One turn of the wheel a day. The prize is drawn here and the phone only shows it; asking again gives the same turn. */
class SpinWheel
{
    public function __construct(private AppServices $services) {}

    /** @throws MarketRejected */
    public function __invoke(Account $account): Spin
    {
        return DB::transaction(function () use ($account) {
            Account::whereKey($account->id)->lockForUpdate()->first();
            if ($spin = self::today($account)) {
                return $spin;
            }
            if (! $this->services->shown()['wheel']) {
                throw new MarketRejected('off', __('The wheel is resting now: come back later.'));
            }
            $prize = $this->draw();
            $coupon = $prize->kind === 'code' ? Coupon::issue($account, $prize->label, $prize->fee, $prize->min_order, $this->services->codeDays()) : null;
            if ($prize->kind === 'points' && $prize->points > 0) {
                $account->points()->create(['points' => $prize->points, 'reason' => 'wheel']);
            }

            return Spin::create([
                'account_id' => $account->id, 'who' => self::who($account), 'day' => self::day(), 'prize_id' => $prize->id,
                'label' => $prize->label, 'kind' => $prize->kind, 'points' => $prize->kind === 'points' ? $prize->points : 0, 'coupon_id' => $coupon?->id,
            ]);
        });
    }

    public static function today(Account $account): ?Spin
    {
        return Spin::with('coupon')->where('who', self::who($account))->where('day', self::day())->first();
    }

    private function draw(): Prize
    {
        $prizes = $this->services->prizes();
        $at = random_int(1, $prizes->sum('weight'));
        foreach ($prizes as $prize) {
            if (($at -= $prize->weight) <= 0) {
                return $prize;
            }
        }

        return $prizes->last();
    }

    private static function who(Account $account): string
    {
        return hash('sha256', $account->phone);
    }

    private static function day(): string
    {
        return now((string) config('pos.timezone'))->toDateString();
    }
}
