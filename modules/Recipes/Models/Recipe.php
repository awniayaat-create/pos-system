<?php

namespace Modules\Recipes\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Recipe extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['yield' => 'string'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(RecipeLine::class)->orderBy('id');
    }
}
