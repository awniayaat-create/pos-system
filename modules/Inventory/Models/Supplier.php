<?php

namespace Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Model;

class Supplier extends Model
{
    protected $table = 'suppliers';

    protected $fillable = ['name', 'phone', 'address', 'notes', 'is_active'];
}
