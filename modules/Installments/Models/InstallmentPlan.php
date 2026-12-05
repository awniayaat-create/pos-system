<?php

namespace Modules\Installments\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InstallmentPlan extends Model
{
    protected $fillable = ['customer_id', 'title', 'total', 'count', 'frequency', 'starts_on', 'status', 'note', 'user_id'];

    protected function casts(): array
    {
        return ['total' => 'integer', 'count' => 'integer', 'starts_on' => 'date'];
    }

    public function dues(): HasMany
    {
        return $this->hasMany(InstallmentDue::class)->orderBy('seq');
    }
}
