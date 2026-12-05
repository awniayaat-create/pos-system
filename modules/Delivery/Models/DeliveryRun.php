<?php

namespace Modules\Delivery\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeliveryRun extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['to_collect' => 'integer', 'out_at' => 'datetime', 'delivered_at' => 'datetime'];
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }
}
