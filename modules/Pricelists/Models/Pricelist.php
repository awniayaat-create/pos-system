<?php

namespace Modules\Pricelists\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Pricelist extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean', 'is_active' => 'boolean'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(PricelistItem::class)->orderBy('id');
    }

    /** What the cashier screen needs to price with this list, also offline. */
    public function toEngine(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'is_default' => $this->is_default,
            'items' => $this->items->map->toEngine()->all(),
        ];
    }
}
