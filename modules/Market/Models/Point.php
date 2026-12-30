<?php

namespace Modules\Market\Models;

use Illuminate\Database\Eloquent\Model;

/** One line of a customer's points: earned with an order or on the wheel, or spent on a code. */
class Point extends Model
{
    protected $table = 'market_points';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['points' => 'integer'];
    }
}
