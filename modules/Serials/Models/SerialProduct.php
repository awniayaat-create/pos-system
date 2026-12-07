<?php

namespace Modules\Serials\Models;

use Illuminate\Database\Eloquent\Model;

class SerialProduct extends Model
{
    protected $primaryKey = 'product_id';

    public $incrementing = false;

    protected $guarded = [];

    protected $casts = ['warranty_months' => 'integer'];
}
