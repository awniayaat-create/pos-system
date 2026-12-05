<?php

namespace Modules\Recipes\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Recipes\Services\RecipeBook;

/** A pizza made from dough that the central kitchen prepares ahead. */
class RecipesSeeder extends Seeder
{
    public function run(RecipeBook $book): void
    {
        $item = fn (string $name, string $uom, int $cost, string $type = 'stockable', int $price = 0, bool $visible = false) => (int) (DB::table('products')->where('name', $name)->value('id')
            ?? DB::table('products')->insertGetId([
                'name' => $name, 'type' => $type, 'uom' => $uom, 'price' => $price, 'cost' => $cost, 'is_active' => true, 'pos_visible' => $visible,
                'created_at' => now(), 'updated_at' => now(),
            ]));
        $flour = $item('طحين', 'kg', 1200);
        $yeast = $item('خميرة', 'kg', 8000);
        $cheese = $item('جبن موزاريلا', 'kg', 14000);
        $tomato = $item('صلصة طماطم', 'kg', 3000);
        $dough = $item('عجينة بيتزا', 'kg', 0);
        $pizza = $item('بيتزا مارغريتا', 'unit', 0, 'consumable', 9000, true);

        $book->save($dough, '10', [
            ['component_id' => $flour, 'quantity' => '10'],
            ['component_id' => $yeast, 'quantity' => '0.2'],
        ], '10 كغم طحين تطلع 10 كغم عجين');
        $book->save($pizza, '1', [
            ['component_id' => $dough, 'quantity' => '0.250'],
            ['component_id' => $cheese, 'quantity' => '0.120', 'waste_percent' => '5'],
            ['component_id' => $tomato, 'quantity' => '0.080'],
        ], 'حجم وسط');
    }
}
