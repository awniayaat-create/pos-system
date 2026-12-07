<?php

namespace Modules\Staff\Models;

use Illuminate\Database\Eloquent\Model;

class StaffProfile extends Model
{
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['monthly_salary' => 'integer'];
    }
}
