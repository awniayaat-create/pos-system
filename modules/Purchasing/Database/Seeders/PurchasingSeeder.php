<?php

namespace Modules\Purchasing\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Purchasing\Services\PurchaseBook;

/** Two suppliers and a sent order, so the screens are not empty. */
class PurchasingSeeder extends Seeder
{
    public function run(PurchaseBook $book): void
    {
        $owner = (int) DB::table('users')->orderBy('id')->value('id');
        $supplier = fn (string $name, string $phone) => (int) (DB::table('suppliers')->where('name', $name)->value('id')
            ?? DB::table('suppliers')->insertGetId(['name' => $name, 'phone' => $phone, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]));
        $dairy = $supplier('ألبان بغداد', '07701112233');
        $supplier('مخازن الرشيد للمواد الغذائية', '07809998877');

        $products = DB::table('products')->where('type', 'stockable')->orderBy('id')->limit(3)->get(['id', 'cost']);
        if (! $owner || $products->isEmpty()) {
            return;
        }
        $order = $book->save(null, ['supplier_id' => $dairy, 'expected_on' => now()->addDays(2)->toDateString(), 'lines' => $products->map(fn ($p) => [
            'product_id' => $p->id, 'quantity' => '20', 'unit_cost' => max(250, (int) $p->cost),
        ])->all()], $owner);
        $order->update(['state' => 'sent', 'sent_at' => now()]);
        $book->bill($dairy, 150000, 'F-1021', $owner, date: now()->subDays(40)->toDateString());
    }
}
