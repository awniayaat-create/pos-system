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

    public function location(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(StockLocation::class, 'location_id');
    }
}
