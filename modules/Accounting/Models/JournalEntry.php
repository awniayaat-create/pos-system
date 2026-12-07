<?php

namespace Modules\Accounting\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JournalEntry extends Model
{
    use DateOnly;

    protected $guarded = ['id'];

    protected $casts = [];

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function toRow(): array
    {
        return [
            'id' => $this->id, 'number' => $this->number, 'date' => $this->date->toDateString(), 'source' => $this->source,
            'source_id' => $this->source_id, 'memo' => $this->memo, 'reversal_of' => $this->reversal_of, 'user' => $this->user?->name,
            'total' => (int) $this->lines->sum('debit'),
            'lines' => $this->lines->map(fn (JournalLine $l) => [
                'id' => $l->id, 'account_id' => $l->account_id, 'code' => $l->account?->code, 'account' => $l->account?->name,
                'debit' => $l->debit, 'credit' => $l->credit, 'memo' => $l->memo, 'partner' => $l->partner,
            ])->all(),
        ];
    }
}
