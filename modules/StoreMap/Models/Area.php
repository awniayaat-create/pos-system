<?php

namespace Modules\StoreMap\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Area extends Model
{
    protected $table = 'store_areas';

    protected $fillable = ['name', 'cols', 'rows', 'sort'];

    public function fixtures(): HasMany
    {
        return $this->hasMany(Fixture::class)->orderBy('y')->orderBy('x');
    }
}
