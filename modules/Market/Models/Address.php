<?php

namespace Modules\Market\Models;

use Illuminate\Database\Eloquent\Model;

class Address extends Model
{
    protected $table = 'market_addresses';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['lat' => 'float', 'lng' => 'float', 'is_default' => 'boolean'];
    }

    public function full(): string
    {
        return implode('، ', array_filter([$this->area, $this->details]));
    }

    public function toApp(): array
    {
        return $this->only(['id', 'label', 'area', 'details', 'lat', 'lng', 'is_default']) + ['full' => $this->full()];
    }
}
