<?php

namespace Modules\Market\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** What the app knows about a channel order: whose it is, from which store, and how it was rated. */
class MarketOrder extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['errand' => 'array', 'subtotal' => 'integer', 'delivery_fee' => 'integer', 'discount' => 'integer', 'prep_minutes' => 'integer', 'stars' => 'integer', 'driver_stars' => 'integer'];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function problem(): HasOne
    {
        return $this->hasOne(Problem::class, 'order_uuid', 'uuid');
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }
}
