<?php

namespace Modules\Pricelists\Models;

use Illuminate\Database\Eloquent\Model;

/** Dine-in, takeaway, delivery…: picked on each order, with its own price list and service charge. */
class OrderType extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean', 'is_active' => 'boolean', 'sort' => 'integer'];
    }

    public function toPos(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'icon' => $this->icon,
            'service_percent' => (string) (float) $this->service_percent,
            'pricelist_id' => $this->pricelist_id,
            'is_default' => $this->is_default,
        ];
    }
}
