<?php

namespace Modules\Purchasing\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Inventory\Contracts\StockOperations;
use Modules\Purchasing\Models\PurchaseOrder;
use Modules\Purchasing\Services\PurchaseBook;

/** Receiving a purchase order in the warehouse app: scan what came, then confirm. */
class ScanReceiveController extends Controller
{
    public function index(ProductCatalog $catalog): JsonResponse
    {
        $orders = PurchaseOrder::with('lines')->whereIn('state', ['draft', 'sent'])->latest('id')->limit(30)->get();
        $products = $catalog->findMany($orders->flatMap->lines->pluck('product_id')->unique()->values()->all());
        $suppliers = collect(app(StockOperations::class)->suppliers())->keyBy('id');

        return response()->json(['orders' => $orders->map(fn (PurchaseOrder $o) => [
            'id' => $o->id, 'number' => $o->number, 'supplier' => $suppliers[$o->supplier_id]['name'] ?? '',
            'lines' => $o->lines->map(fn ($l) => ['id' => $l->id, 'product_id' => $l->product_id, 'name' => $products[$l->product_id]->name ?? '#'.$l->product_id, 'ordered' => (string) (float) $l->quantity])->values(),
        ])]);
    }

    public function receive(Request $request, PurchaseOrder $order, PurchaseBook $book): JsonResponse
    {
        $data = $request->validate([
            'received' => ['required', 'array'],
            'received.*' => ['regex:/^\d{1,9}(\.\d{1,3})?$/'],
            'supplier_reference' => ['nullable', 'string', 'max:64'],
        ]);
        $received = $order->lines->mapWithKeys(fn ($l) => [$l->id => (string) ($data['received'][$l->id] ?? '0')])->all();
        $bill = $book->receive($order, $received, $data['supplier_reference'] ?? null, $request->user()->id);

        return response()->json(['bill' => $bill->number, 'total' => $bill->total]);
    }
}
