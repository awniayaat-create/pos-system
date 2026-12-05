<?php

namespace Modules\Restaurant\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class OptionGroup extends Model
{
    protected $fillable = ['name', 'min_choices', 'max_choices', 'sort'];

    protected function casts(): array
    {
        return ['min_choices' => 'integer', 'max_choices' => 'integer'];
    }

    public function options(): HasMany
    {
        return $this->hasMany(Option::class)->orderBy('sort')->orderBy('id');
    }

    /** @return list<int> */
    public function productIds(): array
    {
        return DB::table('product_option_groups')->where('option_group_id', $this->id)->pluck('product_id')->map(fn ($id) => (int) $id)->all();
    }

    /** @param  list<int>  $productIds */
    public function syncProducts(array $productIds): void
    {
        DB::table('product_option_groups')->where('option_group_id', $this->id)->delete();
        DB::table('product_option_groups')->insert(array_map(fn ($id) => ['product_id' => $id, 'option_group_id' => $this->id, 'sort' => (int) $this->sort], array_values(array_unique($productIds))));
    }

    public function toPos(): array
    {
        return [
            'id' => $this->id, 'name' => $this->name, 'min' => $this->min_choices, 'max' => $this->max_choices,
            'options' => $this->options->map(fn (Option $o) => ['id' => $o->id, 'name' => $o->name, 'price' => $o->price])->all(),
        ];
    }
}
