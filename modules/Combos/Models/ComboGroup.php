<?php

namespace Modules\Combos\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ComboGroup extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['product_id' => 'integer', 'sort' => 'integer'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(ComboItem::class)->orderBy('sort')->orderBy('id');
    }

    public function toPos(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'items' => $this->items->map(fn (ComboItem $i) => ['id' => $i->id, 'product_id' => $i->product_id, 'extra_price' => $i->extra_price])->all(),
        ];
    }
}
