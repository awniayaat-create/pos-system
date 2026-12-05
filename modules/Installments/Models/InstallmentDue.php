<?php

namespace Modules\Installments\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InstallmentDue extends Model
{
    public $timestamps = false;

    protected $fillable = ['installment_plan_id', 'seq', 'due_on', 'amount', 'paid', 'paid_at'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'amount' => 'integer', 'paid' => 'integer', 'paid_at' => 'datetime'];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(InstallmentPlan::class, 'installment_plan_id');
    }

    public function left(): int
    {
        return max(0, $this->amount - $this->paid);
    }
}
