<?php

namespace Modules\Market\Actions;

use App\Core\Audit\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Catalog\Contracts\ProductEditor;
use Modules\Market\Models\Change;
use Modules\Market\Models\Store;
use Modules\Market\Services\SellerMenu;
use Modules\Market\Support\MarketRejected;

/** Approved: what the seller entered becomes what customers see. */
class ApplyChange
{
    /** @var array<int, array<string, int>> sections by store: a whole menu approved at once reads them once */
    private array $sections = [];

    public function __construct(private ProductEditor $catalog, private SellerMenu $menu) {}

    /** @throws MarketRejected when it is not what the approver looked at */
    public function __invoke(Change $change, int $rev, int $userId): Change
    {
        return DB::transaction(function () use ($change, $rev, $userId) {
            $store = Store::lockForUpdate()->findOrFail($change->store_id);
            $c = Change::lockForUpdate()->find($change->id);
            if (! $c || $c->state !== 'pending' || $c->rev !== $rev) {
                throw new MarketRejected('changed', __('The seller changed this meanwhile: look at it again.'), [], 409);
            }
            if ($c->kind === 'section') {
                unset($this->sections[$store->id]);
            }
            $target = match ($c->kind) {
                'item' => $this->item($store, $c),
                'section' => $this->catalog->saveCategory($c->target_id, $c->data['name'].' · '.$store->name),
                'store' => $this->details($store, $c),
            };
            $c->update(['state' => 'approved', 'reason' => null, 'target_id' => $c->kind === 'store' ? null : $target, 'decided_by' => $userId, 'decided_at' => now()]);
            Audit::log('market_change.approved', $c, ['store' => $store->name, 'name' => $c->data['name'] ?? null, 'price' => $c->data['price'] ?? null], $userId);

            return $c;
        });
    }

    private function item(Store $store, Change $c): int
    {
        $d = $c->data;
        $section = $d['section'] ?? '';
        $known = $this->sections[$store->id] ??= $this->menu->sections($store);
        $category = $section === '' ? $store->root_category_id : ($known[$section] ?? null);
        $category ??= $this->catalog->saveCategory(null, ($section ?: __('Menu')).' · '.$store->name, $store->root_category_id);
        $this->sections[$store->id][$section] = $category;
        if (! $store->root_category_id && ! in_array($category, $store->category_ids ?? [], true)) {
            $store->update(['category_ids' => [...$store->category_ids ?? [], $category]]);
        }
        $id = $this->catalog->saveProduct($c->target_id, ['name' => $d['name'], 'price' => $d['price'], 'category_id' => $category, 'sizes' => $d['sizes'] ?? []] + (isset($d['photo']) ? ['image_path' => $d['photo']] : []));
        DB::table('market_product_details')->updateOrInsert(['product_id' => $id], ['description' => $d['description'] ?? null]);

        return $id;
    }

    private function details(Store $store, Change $c): int
    {
        $d = $c->data;
        foreach (['logo', 'cover'] as $key) {
            if (isset($d[$key])) {
                if ($store->{$key.'_path'} && ! str_contains($store->{$key.'_path'}, '/sample/')) {
                    Storage::disk('public')->delete($store->{$key.'_path'});
                }
                $store->{$key.'_path'} = $d[$key];
            }
        }
        $store->fill(array_intersect_key($d, array_flip(['name', 'description', 'address', 'lat', 'lng', 'tags'])))->save();

        return $store->id;
    }
}
