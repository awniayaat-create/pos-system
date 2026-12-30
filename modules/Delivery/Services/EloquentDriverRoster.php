<?php

namespace Modules\Delivery\Services;

use App\Core\Audit\Audit;
use Modules\Delivery\Contracts\DriverRoster;
use Modules\Delivery\Models\Driver;

class EloquentDriverRoster implements DriverRoster
{
    public function add(int $userId, string $name, ?string $phone): void
    {
        $driver = Driver::updateOrCreate(['user_id' => $userId], ['name' => $name, 'phone' => $phone, 'is_active' => true]);
        Audit::log('driver.created', $driver, ['name' => $driver->name]);
    }
}
