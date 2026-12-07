<?php

namespace Modules\StoreMap\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Slot extends Model
{
    protected $table = 'store_slots';

    protected $fillable = ['fixture_id', 'product_id', 'level', 'position', 'min_quantity'];

    protected function casts(): array
    {
        return ['min_quantity' => 'decimal:3'];
    }

    public function fixture(): BelongsTo
    {
        return $this->belongsTo(Fixture::class);
    }
}
