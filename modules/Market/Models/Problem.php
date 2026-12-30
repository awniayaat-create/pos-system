<?php

namespace Modules\Market\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/** "I have a problem" with an order. Its photo is private: only the back office sees it. */
class Problem extends Model
{
    public const KINDS = ['missing', 'wrong', 'quality', 'late', 'not_arrived', 'driver', 'price', 'other'];

    protected $table = 'market_problems';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::deleting(fn (self $p) => $p->dropPhoto());
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function dropPhoto(): void
    {
        if ($this->photo_path) {
            Storage::disk('local')->delete($this->photo_path);
            $this->photo_path = null;
        }
    }

    public function toApp(): array
    {
        return $this->only(['kind', 'note', 'state', 'answer']) + ['photo' => $this->photo_path !== null, 'code' => $this->coupon?->code, 'sent_at' => $this->created_at?->toIso8601String()];
    }
}
