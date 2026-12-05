<?php

namespace Modules\Purchasing\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SupplierBill extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['total' => 'integer', 'paid' => 'integer', 'bill_date' => 'date', 'due_on' => 'date'];
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SupplierPayment::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    public function scopeOpen(Builder $q): Builder
    {
        return $q->where('state', 'open');
    }

    public function balance(): int
    {
        return $this->total - $this->paid;
    }
}
