<?php

namespace Modules\Sessions\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Sessions\Data\SessionData;

class PosSession extends Model
{
    public const OPENED = 'opened';

    public const CLOSED = 'closed';

    protected $fillable = [
        'pos_config_id', 'number', 'state', 'opened_by', 'closed_by', 'opened_at', 'closed_at',
        'opening_cash', 'closing_cash_expected', 'closing_cash_counted', 'difference', 'difference_reason', 'closing_summary',
    ];

    protected function casts(): array
    {
        return [
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'opening_cash' => 'integer',
            'closing_cash_expected' => 'integer',
            'closing_cash_counted' => 'integer',
            'difference' => 'integer',
            'closing_summary' => 'array',
        ];
    }

    public function config(): BelongsTo
    {
        return $this->belongsTo(PosConfig::class, 'pos_config_id');
    }

    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function cashMoves(): HasMany
    {
        return $this->hasMany(CashMove::class, 'pos_session_id');
    }

    public function isOpen(): bool
    {
        return $this->state === self::OPENED;
    }

    public function name(): string
    {
        return sprintf('%s-%04d', $this->config->code, $this->number);
    }

    public function toData(): SessionData
    {
        return new SessionData($this->id, $this->pos_config_id, $this->config->code, $this->number, $this->state, $this->opened_by, $this->opened_at->toImmutable());
    }
}
