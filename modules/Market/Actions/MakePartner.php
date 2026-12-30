<?php

namespace Modules\Market\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Contracts\ProductEditor;
use Modules\Market\Models\Store;
use Modules\Market\Services\StoreMenu;

/** A store that is in the app already becomes an outside seller's: it keeps its own menu and account from now on. */
class MakePartner
{
    public function __construct(private ProductEditor $catalog, private StoreMenu $menu) {}

    public function __invoke(Store $store): void
    {
        if (! $store->category_ids) {
            throw ValidationException::withMessages(['store' => __('This store sells the whole catalog: give it categories of its own first.')]);
        }
        // A seller may change everything in its sections, so nobody else may sell from them.
        $mine = array_column($this->menu->categories($store), 'id');
        foreach (Store::whereKeyNot($store->id)->get() as $other) {
            if ($other->category_ids && array_intersect($mine, array_column($this->menu->categories($other), 'id'))) {
                throw ValidationException::withMessages(['store' => __(':store sells from the same categories: separate them first.', ['store' => $other->name])]);
            }
        }
        DB::transaction(function () use ($store) {
            $root = $this->catalog->saveCategory(null, $store->name);
            $store->update(['is_partner' => true, 'root_category_id' => $root, 'category_ids' => [$root, ...$store->category_ids]]);
        });
    }
}
