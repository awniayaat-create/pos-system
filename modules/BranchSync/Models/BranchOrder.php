<?php

namespace Modules\BranchSync\Models;

use Illuminate\Database\Eloquent\Model;

class BranchOrder extends Model
{
    protected $fillable = ['branch_id', 'client_key', 'number', 'is_refund', 'total', 'tax', 'ordered_at', 'local_date', 'payments'];

    protected function casts(): array
    {
        return ['is_refund' => 'boolean', 'total' => 'integer', 'tax' => 'integer', 'ordered_at' => 'datetime', 'payments' => 'array'];
    }
}
