<?php

namespace Modules\Market\Models;

use Illuminate\Database\Eloquent\Model;

/** A driver or a shop asking to join. */
class Application extends Model
{
    protected $table = 'market_applications';

    protected $guarded = ['id'];

    public const VEHICLES = ['motorcycle', 'car', 'tuktuk', 'bicycle'];

    public const STATES = ['new', 'contacted', 'accepted', 'rejected'];

    protected function casts(): array
    {
        return ['experienced' => 'boolean', 'age' => 'integer'];
    }

    public function toApp(): array
    {
        return $this->only(['id', 'kind', 'name', 'business', 'state']) + ['sent_at' => $this->created_at?->toIso8601String()];
    }
}
