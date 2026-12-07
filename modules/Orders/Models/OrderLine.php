<?php

namespace Modules\Orders\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderLine extends Model
{
    protected $table = 'pos_order_lines';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'unit_price' => 'integer', 'gross' => 'integer', 'discount' => 'integer', 'subtotal' => 'integer',
            'tax' => 'integer', 'total' => 'integer', 'unit_cost' => 'integer',
            'price_overridden' => 'boolean', 'taxes' => 'array', 'options' => 'array', 'combo' => 'array', 'serials' => 'array',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'pos_order_id');
    }
}
