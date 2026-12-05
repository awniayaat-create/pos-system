<?php

namespace Modules\Catalog\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\Product;
use Modules\Catalog\Models\Tax;

/** Demo shop: a few categories and everyday products priced in IQD. */
class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        if (Product::exists()) {
            return;
        }

        Tax::create(['name' => 'VAT 15%', 'type' => 'percent', 'amount' => 15, 'price_include' => true, 'is_active' => false]);

        $catalog = [
            ['مشروبات', 'Drinks', '#0ea5e9', [
                ['بيبسي 330 مل', 'Pepsi 330ml', 750, '6281100000017'],
                ['ماء 500 مل', 'Water 500ml', 250, '6281100000024'],
                ['عصير برتقال', 'Orange juice', 1500, '6281100000031'],
                ['شاي ليبتون', 'Lipton tea', 2500, '6281100000048'],
            ]],
            ['حلويات', 'Sweets', '#f59e0b', [
                ['كيك شوكولا', 'Chocolate cake', 3000, '6281100000055'],
                ['بسكت', 'Biscuits', 500, '6281100000062'],
                ['شوكولاتة', 'Chocolate bar', 1000, '6281100000079'],
            ]],
            ['منظفات', 'Cleaning', '#10b981', [
                ['صابون', 'Soap', 1250, '6281100000086'],
                ['معجون أسنان', 'Toothpaste', 2750, '6281100000093'],
                ['مسحوق غسيل', 'Washing powder', 6500, '6281100000109'],
            ]],
            ['مواد غذائية', 'Groceries', '#ef4444', [
                ['رز 1 كغم', 'Rice 1kg', 2000, '6281100000116'],
                ['سكر 1 كغم', 'Sugar 1kg', 1500, '6281100000123'],
                ['زيت 1 لتر', 'Oil 1L', 3500, '6281100000130'],
            ]],
        ];

        foreach ($catalog as $i => [$name, $alt, $color, $products]) {
            $category = Category::create(['name' => $name, 'name_alt' => $alt, 'color' => $color, 'sort' => $i]);
            foreach ($products as $j => [$pName, $pAlt, $price, $barcode]) {
                $product = Product::create([
                    'name' => $pName, 'name_alt' => $pAlt, 'category_id' => $category->id,
                    'price' => $price, 'cost' => intdiv($price * 7, 10), 'sort' => $j,
                ]);
                $product->barcodes()->create(['barcode' => $barcode]);
            }
        }

        $meat = Category::create(['name' => 'لحوم', 'name_alt' => 'Meat', 'color' => '#be123c', 'sort' => 10]);
        Product::create(['name' => 'لحم غنم (كغم)', 'name_alt' => 'Lamb (kg)', 'category_id' => $meat->id, 'uom' => 'kg', 'price' => 18000, 'cost' => 14000, 'weighable' => true])
            ->barcodes()->create(['barcode' => '2000001']);

        // A product sold in sizes: the cashier taps it and picks one; each size has its own barcode.
        $drinks = Category::where('name_alt', 'Drinks')->first();
        $juice = Product::create(['name' => 'عصير برتقال طازج', 'name_alt' => 'Fresh orange juice', 'category_id' => $drinks?->id, 'price' => 2000, 'cost' => 900, 'sort' => 99]);
        foreach ([['صغير', 'S', 2000, 900], ['وسط', 'M', 3000, 1300], ['كبير', 'L', 4000, 1700]] as [$size, $code, $price, $cost]) {
            Product::create(['parent_id' => $juice->id, 'variant' => $size, 'name' => 'عصير برتقال طازج - '.$size, 'sku' => 'OJ-'.$code,
                'category_id' => $drinks?->id, 'price' => $price, 'cost' => $cost])->barcodes()->create(['barcode' => '62900000'.ord($code)]);
        }
    }
}
