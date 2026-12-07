<?php

namespace Modules\Accounting\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Account extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean'];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** Debit-normal accounts grow with debits. */
    public function debitNormal(): bool
    {
        return in_array($this->type, ['asset', 'expense'], true);
    }

    public static function byKey(string $key): self
    {
        return static::where('key', $key)->firstOrFail();
    }
}
