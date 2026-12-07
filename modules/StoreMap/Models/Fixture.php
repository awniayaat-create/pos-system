<?php

namespace Modules\StoreMap\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Fixture extends Model
{
    protected $table = 'store_fixtures';

    /** Kinds that hold products (the others are landmarks: checkout, entrance). */
    public const STORAGE = ['shelf', 'wall', 'fridge', 'freezer', 'table', 'pallet'];

    public const KINDS = [...self::STORAGE, 'checkout', 'entrance'];

    protected $fillable = ['area_id', 'code', 'kind', 'x', 'y', 'w', 'h', 'rotation', 'levels', 'bays'];

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function slots(): HasMany
    {
        return $this->hasMany(Slot::class)->orderBy('level')->orderBy('position');
    }

    /** Positions per level: set by hand, or two per grid cell of the front. */
    public function bayCount(): int
    {
        $front = in_array($this->rotation, [90, 270], true) ? $this->h : $this->w;

        return $this->bays ?: max(1, $front * 2);
    }
}
