<?php

namespace Modules\Sessions\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A cashier screen or app, known by the uuid it keeps on the device. */
class Device extends Model
{
    protected $table = 'pos_devices';

    protected $fillable = ['uuid', 'name', 'user_id', 'pos_config_id', 'pos_session_id', 'pending', 'rejected', 'app_version', 'user_agent', 'last_seen_at'];

    protected function casts(): array
    {
        return ['pending' => 'integer', 'rejected' => 'integer', 'last_seen_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function config(): BelongsTo
    {
        return $this->belongsTo(PosConfig::class, 'pos_config_id');
    }

    /** Devices still holding paid orders of a session that the server has not seen. */
    public function scopeHoldingOrders(Builder $query, int $sessionId, ?string $exceptUuid = null): Builder
    {
        return $query->where('pos_session_id', $sessionId)
            ->where('pending', '>', 0)
            ->where('last_seen_at', '>=', now()->subDays(2))
            ->when($exceptUuid, fn ($q, $uuid) => $q->where('uuid', '!=', $uuid));
    }
}
