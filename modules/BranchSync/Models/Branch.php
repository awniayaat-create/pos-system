<?php

namespace Modules\BranchSync\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A shop that sends its sales and stock to this (head office) server. */
class Branch extends Model
{
    protected $fillable = ['code', 'name', 'token_hash', 'is_active', 'last_seen_at', 'last_orders_at', 'last_stock_at', 'pending', 'catalog_version'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'last_seen_at' => 'datetime',
            'last_orders_at' => 'datetime',
            'last_stock_at' => 'datetime',
            'pending' => 'integer',
            'catalog_version' => 'integer',
        ];
    }

    public function orders(): HasMany
    {
        return $this->hasMany(BranchOrder::class);
    }
}
