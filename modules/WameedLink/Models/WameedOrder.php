<?php

namespace Modules\WameedLink\Models;

use Illuminate\Database\Eloquent\Model;

/** One order from the app: where it stands at Wameed, and what Wameed still has to hear. */
class WameedOrder extends Model
{
    public const RANK = ['new' => 0, 'accepted' => 1, 'ready' => 2, 'out' => 3, 'delivered' => 4, 'cancelled' => 5];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['done' => 'boolean', 'attempts' => 'integer'];
    }
}
