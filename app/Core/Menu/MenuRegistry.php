<?php

namespace App\Core\Menu;

use App\Core\Subscription\Subscription;
use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * The back office menu, built from the core's items and each enabled module's
 * module.json "menu" entries. Items the user may not open are left out.
 *
 * A group is one space of the back office (a button on the side rail, named and
 * drawn in resources/js/ui/spaces.js). Inside it, items without a section come
 * first (the daily work), then the named sections in "order"; "Setup" is last.
 */
class MenuRegistry
{
    public const GROUPS = ['main', 'sales', 'delivery', 'restaurant', 'catalog', 'inventory', 'customers', 'reports', 'team', 'system'];

    /** @var array<string, array<string, mixed>> */
    private array $items = [];

    /**
     * @param  array{key: string, route: string, label: string, icon?: string, group?: string, section?: string|null, permission?: string|null, order?: int}  $item
     */
    public function add(array $item): void
    {
        $this->items[$item['key']] = $item + ['icon' => 'circle', 'group' => 'main', 'section' => null, 'permission' => null, 'order' => 100];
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
            'section' => $item['section'] ? __($item['section']) : null,
            'href' => route($item['route'], absolute: false),
            'route' => $item['route'],
        ], array_filter($items, fn ($item) => ($route = Route::getRoutes()->getByName($item['route'])) && ! app(Subscription::class)->locks($route))));
    }
}
