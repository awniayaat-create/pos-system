<?php

namespace Modules\Loyalty\Models;

use Illuminate\Database\Eloquent\Model;

class LoyaltyAccount extends Model
{
    protected $fillable = ['customer_id', 'points', 'earned_total'];

    protected function casts(): array
    {
        return ['points' => 'integer', 'earned_total' => 'integer'];
    }
}
