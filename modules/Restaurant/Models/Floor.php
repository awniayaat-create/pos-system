<?php

namespace Modules\Restaurant\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Floor extends Model
{
    protected $table = 'restaurant_floors';

    protected $fillable = ['pos_config_id', 'name', 'sort', 'markers'];

    /** Points of interest shown in 3D: [{type, label, x, y, w, h}]. */
    public const MARKER_TYPES = ['entrance', 'kitchen', 'cashier', 'bar', 'restroom', 'plant'];

    protected function casts(): array
    {
        return ['markers' => 'array'];
    }

    public function tables(): HasMany
    {
        return $this->hasMany(Table::class)->orderBy('y')->orderBy('x');
    }

    /** Floors a register serves: its own and the shared ones. */
    public function scopeForRegister(Builder $q, int $configId): Builder
    {
        return $q->where(fn ($q) => $q->whereNull('pos_config_id')->orWhere('pos_config_id', $configId))->orderBy('sort')->orderBy('id');
    }
}
