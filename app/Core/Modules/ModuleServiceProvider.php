<?php

namespace App\Core\Modules;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Base class for every module's service provider. It loads the module's
 * migrations, routes and translations by convention, so a module's own
 * provider only has to bind its contracts and listen to events.
 */
abstract class ModuleServiceProvider extends ServiceProvider
{
    abstract protected function moduleName(): string;

    protected function modulePath(string $path = ''): string
    {
        $module = app(ModuleRegistry::class)->find($this->moduleName());

        return rtrim($module->path.'/'.$path, '/');
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom($this->modulePath('Database/migrations'));
        $this->loadJsonTranslationsFrom($this->modulePath('lang'));

        if (! $this->app->routesAreCached()) {
            if (is_file($web = $this->modulePath('routes/web.php'))) {
                Route::middleware('web')->group($web);
            }
            if (is_file($api = $this->modulePath('routes/api.php'))) {
                Route::middleware('api')->prefix('api/v1')->name('api.v1.')->group($api);
            }
        }

        $this->bootModule();
    }

    protected function bootModule(): void {}
}
