<?php

namespace Modules\Market\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** A customer of the delivery app. Not a staff user: its tokens open only the app's own routes. */
class Account extends Model
{
    protected $table = 'market_accounts';

    protected $guarded = ['id'];

    protected $hidden = ['password'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'verified_at' => 'datetime', 'is_blocked' => 'boolean'];
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(Address::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(MarketOrder::class);
    }

    public function favorites(): BelongsToMany
    {
        return $this->belongsToMany(Store::class, 'market_favorites', 'account_id', 'store_id');
    }

    public function points(): HasMany
    {
        return $this->hasMany(Point::class);
    }

    public function notices(): HasMany
    {
        return $this->hasMany(Notice::class);
    }

    public function repeats(): HasMany
    {
        return $this->hasMany(Repeat::class);
    }

    public function problems(): HasMany
    {
        return $this->hasMany(Problem::class);
    }

    public function balance(): int
    {
        return (int) $this->points()->sum('points');
    }

    /** Codes of their own that still work. @return list<array> */
    public function codes(): array
    {
        return Coupon::where('account_id', $this->id)->whereDoesntHave('orders')->orderBy('ends_on')->get()->reject->isOver()->map->toApp()->values()->all();
    }

    public function tokens(): HasMany
    {
        return $this->hasMany(AccountToken::class);
    }

    /** The token for the phone; only its hash stays here. */
    public function issueToken(?string $device): string
    {
        $plain = Str::random(60);
        $this->tokens()->create(['token' => hash('sha256', $plain), 'device' => $device, 'last_used_at' => now()]);

        return $plain;
    }

    /** 9647701234567 → 07701234567, as people write it. */
    public function localPhone(): string
    {
        return str_starts_with($this->phone, '964') ? '0'.substr($this->phone, 3) : $this->phone;
    }

    public function toApp(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'phone' => $this->localPhone(), 'verified' => $this->verified_at !== null];
    }
}
