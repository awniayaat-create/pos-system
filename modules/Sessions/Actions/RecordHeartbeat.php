<?php

namespace Modules\Sessions\Actions;

use App\Models\User;
use Modules\Sessions\Models\Device;

/** A device says it is alive and how many paid orders it still holds. */
class RecordHeartbeat
{
    /** @param array{device_id: string, name?: ?string, config_id?: ?int, session_id?: ?int, pending?: int, rejected?: int, app_version?: ?string} $data */
    public function __invoke(User $user, array $data, ?string $userAgent = null): Device
    {
        return Device::updateOrCreate(['uuid' => $data['device_id']], array_filter([
            'name' => $data['name'] ?? null,
            'user_id' => $user->id,
            'pos_config_id' => $data['config_id'] ?? null,
            'pos_session_id' => $data['session_id'] ?? null,
            'app_version' => $data['app_version'] ?? null,
            'user_agent' => $userAgent ? mb_substr($userAgent, 0, 255) : null,
        ], fn ($v) => $v !== null) + [
            'pending' => (int) ($data['pending'] ?? 0),
            'rejected' => (int) ($data['rejected'] ?? 0),
            'last_seen_at' => now(),
        ]);
    }
}
