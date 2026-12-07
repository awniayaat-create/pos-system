<?php

namespace Modules\Pricelists\Models;

use Illuminate\Database\Eloquent\Model;

class PricelistItem extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['fixed_price' => 'integer'];
    }

    /** @return array{id: int, product_id: ?int, category_id: ?int, min_quantity: string, type: string, fixed_price: int, percent: string} */
    public function toEngine(): array
    {
        return [
            'id' => $this->id,
            'product_id' => $this->product_id !== null ? (int) $this->product_id : null,
            'category_id' => $this->category_id !== null ? (int) $this->category_id : null,
            'min_quantity' => (string) (float) $this->min_quantity,
            'type' => $this->type,
            'fixed_price' => (int) $this->fixed_price,
            'percent' => (string) (float) $this->percent,
        ];
    }
}
