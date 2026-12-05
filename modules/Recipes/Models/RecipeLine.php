<?php

namespace Modules\Recipes\Models;

use Illuminate\Database\Eloquent\Model;

class RecipeLine extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['quantity' => 'string', 'waste_percent' => 'string'];
    }
}
