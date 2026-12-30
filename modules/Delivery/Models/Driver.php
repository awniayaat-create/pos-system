<?php

namespace Modules\Delivery\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Driver extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'is_online' => 'boolean', 'lat' => 'float', 'lng' => 'float', 'located_at' => 'datetime'];
    }

    public function runs(): HasMany
    {
        return $this->hasMany(DeliveryRun::class);
    }
}
