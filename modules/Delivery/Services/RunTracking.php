<?php

namespace Modules\Delivery\Services;

use Modules\Delivery\Contracts\DriverTracking;
use Modules\Delivery\Models\DeliveryRun;

class RunTracking implements DriverTracking
{
    public const FRESH_MINUTES = 10;

    public function forOrder(string $uuid): ?array
    {
        $run = DeliveryRun::with('driver')->where('channel_order_uuid', $uuid)->first();
        if (! $run?->driver) {
            return null;
        }
        $driver = $run->driver;
        $live = $run->delivered_at === null && $driver->located_at?->gt(now()->subMinutes(self::FRESH_MINUTES));

        return [
            'name' => $driver->name,
            'phone' => $driver->phone,
            'lat' => $live ? $driver->lat : null,
            'lng' => $live ? $driver->lng : null,
            'at' => $live ? $driver->located_at->toIso8601String() : null,
        ];
    }
}
