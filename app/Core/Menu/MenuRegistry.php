<?php

namespace App\Core\Menu;

use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * The admin side menu, built from the core's items and each enabled module's
 * module.json "menu" entries. Items the user may not open are left out.
 */
class MenuRegistry
{
    public const GROUPS = ['main', 'sales', 'catalog', 'inventory', 'customers', 'restaurant', 'reports', 'system'];

    /** @var array<string, array<string, mixed>> */
    private array $items = [];

    /**
     * @param  array{key: string, route: string, label: string, icon?: string, group?: string, permission?: string|null, order?: int}  $item
     */
    public function add(array $item): void
    {
        $this->items[$item['key']] = $item + ['icon' => 'circle', 'group' => 'main', 'permission' => null, 'order' => 100];
    }

    /** @return list<array<string, mixed>> */
    public function for(?User $user): array
    {
        if (! $user) {
            return [];
        }

        $items = array_filter($this->items, fn ($item) => ! $item['permission'] || $user->hasPermission($item['permission']));
        usort($items, fn ($a, $b) => [array_search($a['group'], self::GROUPS), $a['order']] <=> [array_search($b['group'], self::GROUPS), $b['order']]);

        return array_values(array_map(fn ($item) => [
            'key' => $item['key'],
            'label' => __($item['label']),
            'icon' => $item['icon'],
            'group' => $item['group'],
            'href' => route($item['route'], absolute: false),
            'route' => $item['route'],
        ], array_filter($items, fn ($item) => Route::has($item['route']))));
    }
}
