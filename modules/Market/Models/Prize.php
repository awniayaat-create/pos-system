<?php

namespace Modules\Market\Models;

use Illuminate\Database\Eloquent\Model;

/** A slice of the wheel of luck. Its weight against the others' is its chance. */
class Prize extends Model
{
    protected $table = 'market_prizes';

    protected $guarded = ['id'];

    public const KINDS = ['none', 'code', 'points'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'fee' => 'integer', 'min_order' => 'integer', 'points' => 'integer', 'weight' => 'integer', 'sort' => 'integer'];
    }
}
