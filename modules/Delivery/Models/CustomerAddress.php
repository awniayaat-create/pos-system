<?php

namespace Modules\Delivery\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerAddress extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['lat' => 'float', 'lng' => 'float', 'last_used_at' => 'datetime'];
    }

    public function full(): string
    {
        return trim(implode('، ', array_filter([$this->area, $this->address])));
    }

    public function toView(): array
    {
        return ['id' => $this->id, 'label' => $this->label, 'area' => $this->area, 'address' => $this->address, 'full' => $this->full(), 'lat' => $this->lat, 'lng' => $this->lng];
    }
}
