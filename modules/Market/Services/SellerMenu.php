<?php

namespace Modules\Market\Services;

use Illuminate\Support\Collection;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Market\Models\Change;
use Modules\Market\Models\Store;

/** A store as its seller sees it: what customers see now, and on top of it what waits for the management. */
class SellerMenu
{
    /** What a store needs before customers can see it. */
    public const FEW = 3;

    public function __construct(private ProductCatalog $catalog) {}

    /** "Grills · Omar Grill" is "Grills" inside the store. */
    public static function short(string $name): string
    {
        return explode(' · ', $name)[0];
    }

    /** @return array<string, int> the store's sections, name → category */
    public function sections(Store $store): array
    {
        $out = [];
        foreach (app(StoreMenu::class)->categories($store) as $c) {
            if ($c['id'] !== $store->root_category_id) {
                $out[self::short($c['name'])] ??= $c['id'];
            }
        }

        return $out;
    }

    /** @return array<int, array{id: int, name: string, description: ?string, price: int, section: string, sizes: list<array{name: string, price: int}>, image: ?string, available: bool, popular: bool}> what is live, by product */
    public function live(Store $store): array
    {
        $out = [];
        foreach (app(StoreMenu::class)->sections($store) as $section) {
            foreach ($section['items'] as $i) {
                $out[$i['id']] = [
                    'id' => $i['id'], 'name' => $i['name'], 'description' => $i['description'], 'price' => $i['price'],
                    'section' => $section['id'] === $store->root_category_id ? '' : self::short($section['name']),
                    'sizes' => array_map(fn ($v) => ['name' => $v['name'], 'price' => $v['price']], $i['variants']),
                    'image' => $i['image'], 'available' => $i['available'], 'popular' => $i['popular'],
                ];
            }
        }

        return $out;
    }

    public function toApp(Store $store): array
    {
        $open = $store->changes()->open()->latest('id')->get();
        $items = $open->where('kind', 'item');
        $byProduct = $items->whereNotNull('target_id')->keyBy('target_id');
        $rows = [];
        foreach ($this->live($store) as $id => $live) {
            $change = $byProduct->get($id);
            $rows[] = $live + ['change' => $change ? $change->toApp() + ['wants' => $this->wants($change)] : null];
        }
        foreach ($items->whereNull('target_id') as $change) {
            $rows[] = ['id' => null] + $this->wants($change) + ['available' => true, 'popular' => false, 'change' => $change->toApp()];
        }
        $details = $open->firstWhere('kind', 'store');
        $names = $open->where('kind', 'section')->keyBy('target_id');

        return [
            'store' => $store->toApp() + ['active' => $store->is_active, 'trusted' => $store->auto_approve, 'commission' => (float) $store->commission, 'change' => $details ? $details->toApp() + ['wants' => ['logo' => $details->photoUrl('logo'), 'cover' => $details->photoUrl('cover')] + $details->data] : null],
            'sections' => array_map(fn ($name, $id) => ['id' => $id, 'name' => $name, 'change' => ($c = $names->get($id)) ? $c->toApp() + ['wants' => $c->data['name']] : null], array_keys($s = $this->sections($store)), $s),
            'items' => $rows,
            'steps' => $this->steps($store, count($rows), $details),
            'open_requested' => $store->open_requested_at !== null,
        ];
    }

    /** An item as it would be. @return array{name: string, description: ?string, price: int, section: string, sizes: array, image: ?string} */
    public function wants(Change $change): array
    {
        $d = $change->data;

        return ['name' => $d['name'], 'description' => $d['description'] ?? null, 'price' => $d['price'], 'section' => $d['section'] ?? '', 'sizes' => $d['sizes'] ?? [], 'image' => $change->photoUrl()];
    }

    /** @return array<string, bool> what is done before the store can open */
    public function steps(Store $store, int $items, ?Change $details): array
    {
        $d = $details?->data ?? [];

        return [
            'items' => $items >= self::FEW,
            'logo' => $store->logo_path !== null || isset($d['logo']),
            'place' => $store->lat !== null || isset($d['lat']),
            'phone' => filled($store->phone),
            'hours' => $store->hours !== null,
        ];
    }

    /** For the bar over the orders. @param Collection<int, Store> $stores @return array<int, array{pending: int, rejected: int}> */
    public static function waiting(Collection $stores): array
    {
        $rows = Change::open()->whereIn('store_id', $stores->pluck('id'))->selectRaw('store_id, state, count(*) as n')->groupBy('store_id', 'state')->get();

        return $stores->mapWithKeys(fn (Store $s) => [$s->id => [
            'pending' => (int) $rows->where('store_id', $s->id)->where('state', 'pending')->sum('n'), 'rejected' => (int) $rows->where('store_id', $s->id)->where('state', 'rejected')->sum('n'),
        ]])->all();
    }
}
