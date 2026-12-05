<?php

namespace Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Model;

class ReorderRule extends Model
{
    protected $table = 'stock_reorder_rules';

    protected $fillable = ['product_id', 'location_id', 'min_quantity', 'max_quantity'];
}
