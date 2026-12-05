<?php

namespace Modules\Recipes\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KitchenBatch extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['cost' => 'integer', 'quantity' => 'string'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
