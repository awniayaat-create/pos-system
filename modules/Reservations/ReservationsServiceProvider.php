<?php

namespace Modules\Reservations;

use App\Core\Hooks\Hooks;
use App\Core\Modules\ModuleServiceProvider;
use App\Core\Settings\SettingsRegistry;
use Illuminate\Console\Scheduling\Schedule;
use Modules\Reservations\Console\RemindReservations;
use Modules\Reservations\Models\Reservation;
use Modules\Restaurant\Contracts\TableDirectory;

class ReservationsServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Reservations';
    }

    protected function bootModule(): void
    {
        $settings = $this->app->make(SettingsRegistry::class);
        $settings->register('reservations.online', 'Reservations', 'boolean', false, 'Customers can book a table online (/book)');
        $settings->register('reservations.duration', 'Reservations', 'number', 90, 'How long a booking holds the table (minutes)');
        $settings->register('reservations.max_party', 'Reservations', 'number', 20, 'Largest party that can book online');
        $settings->register('reservations.remind_hours', 'Reservations', 'number', 3, 'Remind the customer on WhatsApp this many hours before (0 = off)');

        // Today's bookings on the cashier screen (seat them from there).
        $this->app->make(Hooks::class)->add('pos.bootstrap', function (array $props) {
            if (empty($props['restaurant'] ?? null)) {
                return $props;
            }
            $tz = config('pos.timezone', 'UTC');
            $tables = collect(app(TableDirectory::class)->tables())->keyBy('id')->all();
            $props['reservations'] = [
                'enabled' => true,
                'today' => Reservation::whereIn('status', Reservation::ACTIVE)
                    ->whereBetween('starts_at', [now($tz)->startOfDay()->utc(), now($tz)->endOfDay()->utc()])
                    ->orderBy('starts_at')->get()->map->toRow($tables)->all(),
            ];

            return $props;
        });

        if ($this->app->runningInConsole()) {
            $this->commands([RemindReservations::class]);
            $this->callAfterResolving(Schedule::class, fn (Schedule $s) => $s->command('reservations:remind')->everyTenMinutes()->withoutOverlapping(10));
        }
    }
}
