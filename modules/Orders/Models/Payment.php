<?php

namespace Modules\Orders\Models;

use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    protected $table = 'pos_payments';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'tendered' => 'integer', 'paid_at' => 'datetime'];
    }
}
