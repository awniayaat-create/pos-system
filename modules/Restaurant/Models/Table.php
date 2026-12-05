<?php

namespace Modules\Restaurant\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Table extends Model
{
    protected $table = 'restaurant_tables';

    protected $fillable = ['floor_id', 'name', 'seats', 'shape', 'x', 'y', 'w', 'h', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'seats' => 'integer', 'x' => 'integer', 'y' => 'integer', 'w' => 'integer', 'h' => 'integer'];
    }

    public function floor(): BelongsTo
    {
        return $this->belongsTo(Floor::class);
    }

    public function toPos(): array
    {
        return $this->only(['id', 'floor_id', 'name', 'seats', 'shape', 'x', 'y', 'w', 'h']);
    }
}
