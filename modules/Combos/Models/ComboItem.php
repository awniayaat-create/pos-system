<?php

namespace Modules\Combos\Models;

use Illuminate\Database\Eloquent\Model;

class ComboItem extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['product_id' => 'integer', 'extra_price' => 'integer', 'sort' => 'integer'];
    }
}
