<?php

namespace Modules\Market\Models;

use Illuminate\Database\Eloquent\Model;

/** A friend who signed up with a customer's invite code. */
class Invite extends Model
{
    protected $table = 'market_invites';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['rewarded_at' => 'datetime'];
    }
}
