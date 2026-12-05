<?php

namespace Modules\Recipes\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Catalog\Models\Product;
use Modules\Recipes\Services\RecipeBook;

/** A pizza made from dough that the central kitchen prepares ahead. */
class RecipesSeeder extends Seeder
{
    public function run(RecipeBook $book): void
    {
        $item = fn (string $name, string $uom, int $cost, string $type = 'stockable', int $price = 0, bool $visible = false) => Product::firstOrCreate(['name' => $name], [
            'type' => $type, 'uom' => $uom, 'price' => $price, 'cost' => $cost, 'is_active' => true, 'pos_visible' => $visible,
        ]);
        $flour = $item('طحين', 'kg', 1200);
        $yeast = $item('خميرة', 'kg', 8000);
        $cheese = $item('جبن موزاريلا', 'kg', 14000);
        $tomato = $item('صلصة طماطم', 'kg', 3000);
        $dough = $item('عجينة بيتزا', 'kg', 0);
        $pizza = $item('بيتزا مارغريتا', 'unit', 0, 'consumable', 9000, true);

        $book->save($dough->id, '10', [
            ['component_id' => $flour->id, 'quantity' => '10'],
            ['component_id' => $yeast->id, 'quantity' => '0.2'],
        ], '10 كغم طحين تطلع 10 كغم عجين');
        $book->save($pizza->id, '1', [
            ['component_id' => $dough->id, 'quantity' => '0.250'],
            ['component_id' => $cheese->id, 'quantity' => '0.120', 'waste_percent' => '5'],
            ['component_id' => $tomato->id, 'quantity' => '0.080'],
        ], 'حجم وسط');
    }
}
