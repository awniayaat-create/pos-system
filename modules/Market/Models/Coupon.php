<?php

namespace Modules\Market\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Market\Support\Discount;

/** A code that lowers the delivery fee or takes money off the food: anyone's, or one customer's own (won on the wheel, or bought with points). */
class Coupon extends Model
{
    protected $table = 'market_coupons';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'ends_on' => 'date:Y-m-d', 'fee' => 'integer', 'percent' => 'integer', 'amount' => 'integer', 'min_order' => 'integer', 'max_uses' => 'integer', 'per_account' => 'integer'];
    }

    public function orders(): HasMany
    {
        return $this->hasMany(MarketOrder::class);
    }

    public function isOver(): bool
    {
        return ! $this->is_active || ($this->ends_on && $this->ends_on->toDateString() < now((string) config('pos.timezone'))->toDateString());
    }

    public function isFood(): bool
    {
        return $this->gives === 'food';
    }

    /** What it takes off the food. */
    public function off(int $subtotal): int
    {
        return $this->isFood() ? Discount::of($subtotal, $this->percent, $this->amount) : 0;
    }

    /** Money off the food for one customer, used once. */
    public static function issueFood(Account $account, string $title, int $amount, int $minOrder, int $days): self
    {
        return self::issue($account, $title, 0, $minOrder, $days, ['gives' => 'food', 'amount' => $amount]);
    }

    /** A code for one customer, used once: the delivery costs [fee]. */
    public static function issue(Account $account, string $title, int $fee, int $minOrder, int $days, array $more = []): self
    {
        do {
            $code = 'Q'.substr(str_shuffle(str_repeat('ABCDEFGHJKMNPRSTUVWXYZ23456789', 3)), 0, 7);
        } while (self::where('code', $code)->exists());

        return self::create($more + [
            'code' => $code, 'title' => $title, 'fee' => $fee, 'min_order' => $minOrder, 'max_uses' => 1, 'per_account' => 1, 'account_id' => $account->id,
            'ends_on' => now((string) config('pos.timezone'))->addDays($days)->toDateString(), 'is_active' => true,
        ]);
    }

    public function toApp(): array
    {
        return ['code' => $this->code, 'title' => $this->title, 'min_order' => $this->min_order, 'ends_on' => $this->ends_on?->toDateString()];
    }
}
