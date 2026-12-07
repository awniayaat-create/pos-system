<?php

namespace Modules\Pricelists\Actions;

use App\Core\Audit\Audit;
use Illuminate\Support\Facades\DB;
use Modules\Pricelists\Models\Pricelist;

/** Creates or updates a price list with its rules and customers. */
class SavePricelist
{
    /** @param  array{list: array, items: list<array>, customer_ids: list<int>}  $data */
    public function __invoke(array $data, ?Pricelist $list = null): Pricelist
    {
        return DB::transaction(function () use ($data, $list) {
            $created = $list === null;
            $list ??= new Pricelist;
            $list->fill($data['list'])->save();
            if ($list->is_default) {
                Pricelist::whereKeyNot($list->id)->update(['is_default' => false]);
            }
            $list->items()->delete();
            foreach ($data['items'] as $item) {
                $list->items()->create($item);
            }
            DB::table('pricelist_customer')->where('pricelist_id', $list->id)->delete();
            DB::table('pricelist_customer')->whereIn('customer_id', $data['customer_ids'])->delete(); // a customer has one list
            DB::table('pricelist_customer')->insert(array_map(fn ($id) => ['customer_id' => $id, 'pricelist_id' => $list->id], $data['customer_ids']));
            Audit::log($created ? 'pricelist.created' : 'pricelist.updated', $list, $data);

            return $list;
        });
    }
}
