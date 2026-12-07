<?php

namespace Modules\SelfOrder\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class OrderPoint extends Model
{
    protected $table = 'self_order_points';

    protected $guarded = ['id'];

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public static function newToken(): string
    {
        return Str::lower(Str::random(24));
    }

    public function url(): string
    {
        return route('self-order.menu', $this->token);
    }
}
