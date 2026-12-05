<?php

namespace Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Model;

class PickingLine extends Model
{
    public $timestamps = false;

    protected $table = 'stock_picking_lines';

    protected $fillable = ['stock_picking_id', 'product_id', 'quantity', 'unit_cost', 'lot_code', 'expires_on'];

    protected function casts(): array
    {
        return ['unit_cost' => 'integer'];
    }
}
