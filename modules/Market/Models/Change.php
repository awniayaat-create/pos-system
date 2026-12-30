<?php

namespace Modules\Market\Models;

use App\Core\Photos\PhotoStore;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/** What a seller entered and customers do not see yet. */
class Change extends Model
{
    /** The photos a change can carry. */
    public const PHOTOS = ['photo', 'logo', 'cover'];

    protected $table = 'market_changes';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => 'array', 'rev' => 'integer', 'target_id' => 'integer', 'decided_at' => 'datetime'];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Waiting, or sent back to be corrected. */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('state', ['pending', 'rejected']);
    }

    public function photoUrl(string $key = 'photo'): ?string
    {
        return ($path = $this->data[$key] ?? null) ? url(PhotoStore::url($path)) : null;
    }

    /** Takes it back, with photos nobody else uses. */
    public function discard(): void
    {
        foreach (self::PHOTOS as $key) {
            if ($path = $this->data[$key] ?? null) {
                Storage::disk('public')->delete($path);
            }
        }
        $this->delete();
    }

    public function toApp(): array
    {
        return $this->only(['id', 'kind', 'target_id', 'state', 'reason', 'rev']);
    }
}
