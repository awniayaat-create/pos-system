<?php

namespace Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockLot extends Model
{
    protected $table = 'stock_lots';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['expires_on' => 'date', 'quantity' => 'string'];
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class);
    }
}
