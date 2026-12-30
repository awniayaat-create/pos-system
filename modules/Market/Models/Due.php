<?php

namespace Modules\Market\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** One line of a store's account with the shop. Never changed: a mistake is put right with a correction. */
class Due extends Model
{
    protected $table = 'market_dues';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Dues are only added to.'));
        static::deleting(fn () => throw new LogicException('Dues are only added to.'));
    }

    protected function casts(): array
    {
        return ['sales' => 'integer', 'commission' => 'integer', 'amount' => 'integer', 'cash_at_store' => 'boolean'];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function toApp(): array
    {
        return $this->only(['id', 'kind', 'number', 'sales', 'commission', 'amount', 'cash_at_store', 'note']) + ['at' => $this->created_at?->toIso8601String()];
    }
}
