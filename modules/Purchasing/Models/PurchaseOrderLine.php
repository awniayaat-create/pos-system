<?php

namespace Modules\Purchasing\Models;

use Illuminate\Database\Eloquent\Model;

class PurchaseOrderLine extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['unit_cost' => 'integer', 'quantity' => 'string', 'received_quantity' => 'string'];
    }
}
