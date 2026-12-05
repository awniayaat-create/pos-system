<?php

namespace Modules\Restaurant\Services;

use Illuminate\Support\Facades\DB;
use Modules\Orders\Contracts\ProductOptions;
use Modules\Restaurant\Models\Option;

class EloquentProductOptions implements ProductOptions
{
    public function resolve(int $productId, array $optionIds): ?array
    {
        if ($optionIds === []) {
            return ['extra' => 0, 'options' => []];
        }
        $groups = DB::table('product_option_groups')->where('product_id', $productId)->pluck('option_group_id')->map(fn ($id) => (int) $id)->all();
        $options = Option::whereIn('id', $optionIds)->whereIn('option_group_id', $groups)->orderBy('sort')->orderBy('id')->get();
        if ($options->count() !== count($optionIds)) {
            return null;
        }

        return [
            'extra' => (int) $options->sum('price'),
            'options' => $options->map(fn (Option $o) => ['id' => $o->id, 'name' => $o->name, 'price' => $o->price])->values()->all(),
        ];
    }
}
