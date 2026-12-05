<?php

namespace Modules\BranchSync\Models;

use Illuminate\Database\Eloquent\Model;

/** A paid order at this branch, waiting to reach head office (or sent, with sent_at). */
class OutboxEntry extends Model
{
    protected $table = 'branch_outbox';

    protected $fillable = ['order_id', 'payload', 'sent_at', 'attempts', 'error'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'sent_at' => 'datetime', 'attempts' => 'integer'];
    }
}
