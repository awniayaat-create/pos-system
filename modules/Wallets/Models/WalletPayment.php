<?php

namespace Modules\Wallets\Models;

use Illuminate\Database\Eloquent\Model;

class WalletPayment extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'integer'];
    }
}
