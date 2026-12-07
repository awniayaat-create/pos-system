<?php

namespace Modules\Invoices\Models;

use Illuminate\Database\Eloquent\Model;

class SalesDocumentLine extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['unit_price' => 'integer', 'subtotal' => 'integer', 'tax' => 'integer', 'total' => 'integer'];
}
