<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One photo's original in Google Drive (App\Core\Photos). */
class PhotoBackup extends Model
{
    public const MAX_TRIES = 8;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'tries' => 'integer'];
    }
}
