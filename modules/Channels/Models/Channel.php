<?php

namespace Modules\Channels\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Channel extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return ['token' => 'encrypted', 'auto_accept' => 'boolean', 'is_active' => 'boolean', 'commission_percent' => 'float'];
    }

    public function orders(): HasMany
    {
        return $this->hasMany(ChannelOrder::class);
    }

    public function toPos(): array
    {
        return ['id' => $this->id, 'code' => $this->code, 'name' => $this->name, 'kind' => $this->kind, 'color' => $this->color, 'payment_method_id' => $this->payment_method_id];
    }
}
