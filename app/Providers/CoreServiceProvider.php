<?php

namespace App\Providers;

use App\Core\Hooks\Hooks;
use App\Core\Menu\MenuRegistry;
use App\Core\Modules\ModuleRegistry;
use App\Core\Permissions\PermissionRegistry;
use App\Core\Permissions\Roles;
use App\Core\Settings\SettingsRegistry;
use App\Core\Subscription\Subscription;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * Boots the core registries, then registers every enabled module's service
 * provider (in dependency order) and its permissions and menu items.
 */
class CoreServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ModuleRegistry::class, fn () => new ModuleRegistry(config('pos.module_paths')));
        $this->app->singleton(PermissionRegistry::class);
        $this->app->singleton(SettingsRegistry::class);
        $this->app->singleton(MenuRegistry::class);
        $this->app->singleton(Hooks::class);
        $this->app->singleton(Subscription::class);

        $this->registerCorePermissions();
        $this->registerCoreSettings();

        foreach ($this->app->make(ModuleRegistry::class)->enabled() as $module) {
            foreach ($module->permissions as $permission) {
                $this->app->make(PermissionRegistry::class)->register(
                    is_array($permission) ? $permission['key'] : $permission,
                    $module->name,
                    is_array($permission) ? ($permission['defaults'] ?? []) : [],
                );
            }
            foreach ($module->menu as $item) {
                $this->app->make(MenuRegistry::class)->add($item + ['label' => $module->title('en')]);
            }
            if ($module->provider && class_exists($module->provider)) {
                $this->app->register($module->provider);
            }
        }
    }

    public function boot(): void
    {
        // Every registered permission is a Gate ability: @can('pos.refund'), $user->can(...).
        Gate::before(function (User $user, string $ability) {
            $registry = $this->app->make(PermissionRegistry::class);

            return $registry->has($ability) ? $user->hasPermission($ability) : null;
        });

        $menu = $this->app->make(MenuRegistry::class);
        $menu->add(['key' => 'dashboard', 'route' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'layout-dashboard', 'group' => 'main', 'order' => 0]);
        $menu->add(['key' => 'manager-app', 'route' => 'manager', 'label' => 'Manager app', 'icon' => 'gauge', 'group' => 'reports', 'permission' => 'manager.app', 'order' => 5]);
        $menu->add(['key' => 'users', 'route' => 'admin.users.index', 'label' => 'Users', 'icon' => 'users', 'group' => 'team', 'permission' => 'users.manage', 'order' => 30]);
        $menu->add(['key' => 'roles', 'route' => 'admin.roles.index', 'label' => 'Roles & permissions', 'icon' => 'shield-check', 'group' => 'team', 'permission' => 'roles.manage', 'order' => 35]);
        $menu->add(['key' => 'modules', 'route' => 'admin.modules.index', 'label' => 'Modules', 'icon' => 'blocks', 'group' => 'system', 'permission' => 'settings.manage', 'order' => 10]);
        $menu->add(['key' => 'settings', 'route' => 'admin.settings.index', 'label' => 'Settings', 'icon' => 'settings', 'group' => 'system', 'permission' => 'settings.manage', 'order' => 5]);
        $menu->add(['key' => 'photos', 'route' => 'admin.photos.index', 'label' => 'Product photos', 'icon' => 'image', 'group' => 'system', 'permission' => 'settings.manage', 'order' => 25]);
        $menu->add(['key' => 'activity', 'route' => 'admin.activity.index', 'label' => 'Activity log', 'icon' => 'history', 'group' => 'team', 'permission' => 'activity.view', 'order' => 40]);
        if (config('subscription.enabled')) {
            $menu->add(['key' => 'subscription', 'route' => 'subscription', 'label' => 'Subscription', 'icon' => 'key-round', 'group' => 'system', 'permission' => 'subscription.manage', 'order' => 40]);
        }
        if (config('subscription.vendor')) {
            $menu->add(['key' => 'shops', 'route' => 'admin.shops.index', 'label' => 'Shops & sign-ups', 'icon' => 'store', 'group' => 'system', 'permission' => 'subscription.vendor', 'order' => 42]);
        }
        $menu->add(['key' => 'help', 'route' => 'help', 'label' => 'User guide', 'icon' => 'book-open', 'group' => 'system', 'section' => 'Help', 'order' => 90]);
        $menu->add(['key' => 'ui-kit', 'route' => 'ui-kit', 'label' => 'UI kit', 'icon' => 'palette', 'group' => 'system', 'section' => 'Help', 'permission' => 'settings.manage', 'order' => 95]);
    }

    private function registerCorePermissions(): void
    {
        $permissions = $this->app->make(PermissionRegistry::class);
        $permissions->register('users.manage', 'System', [Roles::MANAGER]);
        $permissions->register('roles.manage', 'System');
        $permissions->register('settings.manage', 'System');
        $permissions->register('activity.view', 'System', [Roles::MANAGER, Roles::ACCOUNTANT]);
        $permissions->register('admin.access', 'System', [Roles::MANAGER, Roles::STOCK_KEEPER, Roles::ACCOUNTANT]);
        $permissions->register('manager.app', 'System', [Roles::MANAGER]);
        $permissions->register('subscription.manage', 'System');
        $permissions->register('subscription.vendor', 'System');
    }

    private function registerCoreSettings(): void
    {
        $settings = $this->app->make(SettingsRegistry::class);
        $settings->register('company.name', 'Company', 'text', 'Nuqta POS', 'Business name');
        $settings->register('company.phone', 'Company', 'text', null, 'Phone');
        $settings->register('company.address', 'Company', 'text', null, 'Address');
        $settings->register('company.tax_id', 'Company', 'text', null, 'Tax number');
        $settings->register('appearance.primary_color', 'Appearance', 'color', '#2340d9', 'Brand colour');
        // Cashier sounds: the shop's defaults; each device can still change its own.
        $settings->register('sound.enabled', 'Sound', 'boolean', true, 'Play sounds on the cashier screen');
        $settings->register('sound.volume', 'Sound', 'number', 60, 'Sound volume (0 to 100)');
        $settings->register('sound.theme', 'Sound', 'select', 'classic', 'Sound style', ['classic' => 'Classic register', 'soft' => 'Soft', 'digital' => 'Digital']);
        $settings->register('sound.keys', 'Sound', 'boolean', false, 'Click on every key press');
        $settings->register('locale.default', 'Language', 'select', 'ar', 'Default language', ['ar' => 'العربية', 'ckb' => 'کوردی', 'en' => 'English']);
    }
}
