<?php

namespace Modules\Market\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A code that lowers the delivery fee. */
class Coupon extends Model
{
    protected $table = 'market_coupons';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'ends_on' => 'date:Y-m-d', 'fee' => 'integer', 'min_order' => 'integer', 'max_uses' => 'integer', 'per_account' => 'integer'];
    }

    public function orders(): HasMany
    {
        return $this->hasMany(MarketOrder::class);
    }

    public function isOver(): bool
    {
        return ! $this->is_active || ($this->ends_on && $this->ends_on->toDateString() < now((string) config('pos.timezone'))->toDateString());
    }
}
