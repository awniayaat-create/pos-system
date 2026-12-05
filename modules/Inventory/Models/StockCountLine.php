<?php

namespace Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Model;

class StockCountLine extends Model
{
    public $timestamps = false;

    protected $fillable = ['stock_count_id', 'product_id', 'expected', 'counted'];
}
