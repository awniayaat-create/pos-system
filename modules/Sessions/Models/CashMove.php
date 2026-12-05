<?php

namespace Modules\Sessions\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashMove extends Model
{
    protected $table = 'pos_cash_moves';

    protected $fillable = ['pos_session_id', 'type', 'amount', 'reason', 'user_id', 'approved_by'];

    protected function casts(): array
    {
        return ['amount' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** +amount for cash put in, −amount for cash taken out. */
    public function signedAmount(): int
    {
        return $this->type === 'in' ? $this->amount : -$this->amount;
    }
}
