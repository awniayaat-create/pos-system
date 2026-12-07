<?php

namespace Modules\Invoices\Models;

use Illuminate\Database\Eloquent\Model;

class SalesDocumentPayment extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['amount' => 'integer', 'paid_on' => 'date'];
}
