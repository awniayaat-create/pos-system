<?php

namespace Modules\Customers\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Customers\Data\CustomerData;
use Modules\Customers\Database\Factories\CustomerFactory;

class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = ['name', 'phone', 'email', 'address', 'tax_id', 'allow_credit', 'credit_limit', 'notes', 'is_active'];

    protected $attributes = ['is_active' => true, 'allow_credit' => false, 'credit_limit' => 0, 'balance' => 0];

    protected function casts(): array
    {
        return ['allow_credit' => 'boolean', 'credit_limit' => 'integer', 'balance' => 'integer', 'is_active' => 'boolean'];
    }

    protected static function newFactory(): CustomerFactory
    {
        return CustomerFactory::new();
    }

    public function ledger(): HasMany
    {
        return $this->hasMany(LedgerEntry::class);
    }

    /** How much more this customer may owe; null = no limit. */
    public function creditAvailable(): ?int
    {
        if (! $this->allow_credit) {
            return 0;
        }

        return $this->credit_limit > 0 ? max(0, $this->credit_limit - $this->balance) : null;
    }

    public function toData(): CustomerData
    {
        return new CustomerData($this->id, $this->name, $this->phone, $this->allow_credit, $this->credit_limit, $this->balance, $this->is_active);
    }
}
