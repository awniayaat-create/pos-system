<?php

namespace Modules\StoreMap\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\StoreMap\Models\Area;
use Modules\StoreMap\Models\Fixture;

/** A demo sales floor: shelves, fridges, a freezer, a display table, checkouts, with the demo products on them. */
class StoreMapSeeder extends Seeder
{
    public function run(): void
    {
        if (Area::exists()) {
            return;
        }
        $area = Area::create(['name' => 'صالة البيع', 'cols' => 30, 'rows' => 20, 'sort' => 1]);
        $layout = [
            ['W1', 'wall', 2, 0, 18, 1, 0, 5],
            ['F1', 'fridge', 21, 0, 4, 2, 0, 4],
            ['F2', 'fridge', 25, 0, 4, 2, 0, 4],
            ['A1', 'shelf', 3, 4, 10, 2, 180, 4],
            ['A2', 'shelf', 3, 6, 10, 2, 0, 4],
            ['B1', 'shelf', 16, 4, 10, 2, 180, 4],
            ['B2', 'shelf', 16, 6, 10, 2, 0, 4],
            ['A3', 'shelf', 3, 10, 10, 2, 0, 4],
            ['B3', 'shelf', 16, 10, 10, 2, 0, 4],
            ['Z1', 'freezer', 0, 4, 2, 5, 90, 1],
            ['T1', 'table', 12, 14, 5, 3, 0, 1],
            ['P1', 'pallet', 26, 14, 3, 3, 0, 3],
            ['C1', 'checkout', 2, 15, 3, 2, 0, 1],
            ['C2', 'checkout', 6, 15, 3, 2, 0, 1],
            ['', 'entrance', 19, 19, 5, 1, 0, 1],
        ];
        $products = DB::table('products')->where('is_active', true)->whereNull('deleted_at')->whereNull('parent_id')->where('type', '!=', 'service')->orderBy('id')->pluck('id')->all();
        // Each product takes a few places side by side (its facings), like a real shelf.
        $places = 0;
        foreach ($layout as [, $kind, , , $w, $h, $rotation, $levels]) {
            if (in_array($kind, Fixture::STORAGE, true)) {
                $places += $levels * (in_array($rotation, [90, 270], true) ? $h : $w) * 2;
            }
        }
        $run = max(1, (int) ceil($places / max(1, count($products))));
        $i = 0;
        foreach ($layout as [$code, $kind, $x, $y, $w, $h, $rotation, $levels]) {
            $fixture = $area->fixtures()->create(['code' => $code ?: 'المدخل', 'kind' => $kind, 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'rotation' => $rotation, 'levels' => $levels]);
            if (! in_array($kind, Fixture::STORAGE, true) || ! $products) {
                continue;
            }
            // Fill most places, leaving a few gaps like a real shop.
            for ($level = 1; $level <= $levels; $level++) {
                for ($pos = 1; $pos <= $fixture->bayCount(); $pos++) {
                    if (($level * 3 + $pos) % 11 === 0) {
                        $i++;

                        continue;
                    }
                    $fixture->slots()->create(['product_id' => $products[intdiv($i++, $run) % count($products)], 'level' => $level, 'position' => $pos, 'min_quantity' => $pos % 5 === 0 ? 5 : null]);
                }
            }
        }
    }
}
