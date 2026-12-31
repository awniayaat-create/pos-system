<?php

namespace Modules\Market\Models;

use Illuminate\Database\Eloquent\Model;

/** One product of a linked store, and the item it is here. */
class LinkItem extends Model
{
    protected $table = 'market_link_items';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => 'array', 'availability' => 'array', 'product_id' => 'integer', 'change_id' => 'integer'];
    }
}
