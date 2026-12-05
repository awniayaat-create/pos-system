<?php

namespace Modules\Recipes;

use App\Core\Modules\ModuleServiceProvider;
use Illuminate\Support\Facades\Event;
use Modules\Inventory\Contracts\StockComponents;
use Modules\Inventory\Events\StockCostsChanged;
use Modules\Recipes\Services\RecipeBook;

class RecipesServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Recipes';
    }

    public function register(): void
    {
        $this->app->singleton(RecipeBook::class);
        // Selling a dish takes its ingredients off the shelf.
        $this->app->singleton(StockComponents::class, fn ($app) => $app->make(RecipeBook::class));
    }

    protected function bootModule(): void
    {
        // Meat got dearer: every dish made with it costs more.
        Event::listen(StockCostsChanged::class, fn (StockCostsChanged $e) => $this->app->make(RecipeBook::class)->refresh($e->productIds));
    }
}
