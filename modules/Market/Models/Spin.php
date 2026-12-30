<?php

namespace Modules\Market\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A customer's turn of the wheel on one day. */
class Spin extends Model
{
    protected $table = 'market_spins';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['points' => 'integer'];
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function toApp(): array
    {
        return ['prize_id' => $this->prize_id, 'label' => $this->label, 'kind' => $this->kind, 'points' => $this->points, 'code' => $this->coupon?->toApp()];
    }
}
