<?php

namespace Modules\Loyalty\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GiftCard extends Model
{
    protected $fillable = ['code', 'initial_amount', 'balance', 'customer_id', 'expires_on', 'is_active', 'note', 'issued_by'];

    protected function casts(): array
    {
        return ['initial_amount' => 'integer', 'balance' => 'integer', 'expires_on' => 'date', 'is_active' => 'boolean'];
    }

    public function moves(): HasMany
    {
        return $this->hasMany(GiftCardMove::class);
    }

    /** Codes are typed by hand at the till: upper case, no spaces or dashes. */
    public static function normalize(?string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $code));
    }

    public function problem(?int $amount = null): ?string
    {
        return match (true) {
            ! $this->is_active => 'inactive',
            $this->expires_on && $this->expires_on->endOfDay()->isPast() => 'expired',
            $amount !== null && $amount > $this->balance => 'short',
            default => null,
        };
    }

    public function toPos(): array
    {
        return ['id' => $this->id, 'code' => $this->code, 'balance' => $this->balance, 'expires_on' => $this->expires_on?->toDateString(), 'problem' => $this->problem()];
    }
}
