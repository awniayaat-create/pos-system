<?php

namespace Modules\Restaurant\Models;

use Illuminate\Database\Eloquent\Model;

class Station extends Model
{
    protected $table = 'kitchen_stations';

    protected $fillable = ['name', 'category_ids', 'printer', 'is_active'];

    protected function casts(): array
    {
        return ['category_ids' => 'array', 'is_active' => 'boolean'];
    }

    public function toPos(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'category_ids' => array_map('intval', $this->category_ids ?? []), 'printer' => $this->printer];
    }
}
