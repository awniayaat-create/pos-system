<?php

namespace Modules\Loyalty\Models;

use Illuminate\Database\Eloquent\Model;

class GiftCardMove extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'integer'];
    }
}
