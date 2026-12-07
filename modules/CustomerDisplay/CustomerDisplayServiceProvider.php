<?php

namespace Modules\CustomerDisplay;

use App\Core\Hooks\Hooks;
use App\Core\Modules\ModuleServiceProvider;
use App\Core\Settings\SettingsRegistry;
use App\Models\Setting;
use Illuminate\Support\Facades\URL;

class CustomerDisplayServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'CustomerDisplay';
    }

    protected function bootModule(): void
    {
        $this->app->make(SettingsRegistry::class)->register('display.welcome', 'Customer display', 'text', 'أهلاً وسهلاً', 'Welcome text on the customer display');

        // The cashier screen mirrors its order to a second screen: a window on the same computer
        // (BroadcastChannel, works offline) or another device through the server (signed link).
        $this->app->make(Hooks::class)->add('pos.bootstrap', function (array $props) {
            $id = $props['config']['id'];
            $props['customerDisplay'] = [
                'local_url' => route('pos.display.show', $id),
                'remote_url' => URL::signedRoute('display.public', ['posConfig' => $id]),
                'push_url' => route('pos.display.push', $id),
                'welcome' => (string) Setting::get('display.welcome', ''),
            ];

            return $props;
        });
    }
}
