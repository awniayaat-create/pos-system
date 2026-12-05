<?php

namespace Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Model;

class StockQuant extends Model
{
    protected $fillable = ['product_id', 'location_id', 'quantity'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3'];
    }
}
