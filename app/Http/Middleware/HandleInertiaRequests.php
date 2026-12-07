<?php

namespace App\Http\Middleware;

use App\Core\Menu\MenuRegistry;
use App\Core\Money\Money;
use App\Core\Permissions\PermissionRegistry;
use App\Core\Subscription\Subscription;
use App\Models\Setting;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $locale = app()->getLocale();

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user?->only(['id', 'name', 'email', 'role', 'locale']),
                // Every permission the user holds, for hiding buttons. The server checks again.
                'can' => fn () => $user
                    ? array_values(array_filter(array_keys(app(PermissionRegistry::class)->all()), fn ($p) => $user->hasPermission($p)))
                    : [],
            ],
            'app' => [
                'name' => Setting::get('company.name'),
                'locale' => $locale,
                'dir' => config("pos.locales.{$locale}.dir", 'ltr'),
                'locales' => config('pos.locales'),
                'primaryColor' => Setting::get('appearance.primary_color'),
                'currency' => ['code' => Money::currency(), 'decimals' => Money::decimals(), 'symbol' => __(Money::currency())],
                'foreignCurrencies' => config('pos.foreign_currencies'),
                'sound' => [
                    'enabled' => (bool) Setting::get('sound.enabled', true),
                    'volume' => max(0, min(100, (int) Setting::get('sound.volume', 60))),
                    'theme' => (string) Setting::get('sound.theme', 'classic'),
                    'keys' => (bool) Setting::get('sound.keys', false),
                ],
            ],
            'menu' => fn () => app(MenuRegistry::class)->for($user),
            // Warnings before the subscription runs out (null while subscriptions are off).
            'subscription' => fn () => $user && config('subscription.enabled') ? array_intersect_key(app(Subscription::class)->status(), array_flip(['state', 'until', 'days_left'])) + ['grace' => config('subscription.grace_days')] : null,
            'translations' => fn () => $this->translations($locale),
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }

    /** @return array<string, string> */
    private function translations(string $locale): array
    {
        return app('translator')->getLoader()->load($locale, '*', '*');
    }
}
