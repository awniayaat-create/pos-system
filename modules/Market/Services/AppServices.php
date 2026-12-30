<?php

namespace Modules\Market\Services;

use App\Models\Setting;
use Illuminate\Database\Eloquent\Collection;
use Modules\Market\Models\MarketOrder;
use Modules\Market\Models\Point;
use Modules\Market\Models\Prize;

/** Which of the app's services are on, and how they are set. */
class AppServices
{
    /** @return array{jobs: bool, join: bool, wheel: bool, points: bool, invite: bool, repeat: bool} */
    public function shown(): array
    {
        return ['jobs' => $this->on('jobs'), 'join' => $this->on('join'), 'wheel' => $this->on('wheel') && $this->prizes()->count() > 1, 'points' => $this->on('points'),
            'invite' => $this->on('invite') && (int) Setting::get('market.invite_amount', 2000) > 0, 'repeat' => $this->on('repeat')];
    }

    public function on(string $service): bool
    {
        return (bool) Setting::get("market.$service", true);
    }

    public function perOrder(): int
    {
        return max(0, (int) Setting::get('market.points_per_order', 10));
    }

    public function goal(): int
    {
        return max(1, (int) Setting::get('market.points_goal', 100));
    }

    public function codeDays(): int
    {
        return max(1, (int) Setting::get('market.code_days', 7));
    }

    /** The wheel's slices in their order, each with some chance. Points are left out while they are switched off. @return Collection<int, Prize> */
    public function prizes(): Collection
    {
        return Prize::where('is_active', true)->where('weight', '>', 0)->when(! $this->on('points'), fn ($q) => $q->where('kind', '!=', 'points'))->orderBy('sort')->orderBy('id')->get();
    }

    /** Points for a finished order of the app, once however often it is said. */
    public function earn(string $uuid): void
    {
        $account = $this->on('points') && $this->perOrder() > 0 ? MarketOrder::where('uuid', $uuid)->value('account_id') : null;
        if ($account) {
            Point::insertOrIgnore(['account_id' => $account, 'points' => $this->perOrder(), 'reason' => 'order', 'order_uuid' => $uuid, 'created_at' => now(), 'updated_at' => now()]);
        }
    }
}
