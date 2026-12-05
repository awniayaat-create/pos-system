<?php

namespace Modules\BranchSync\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\BranchSync\Models\Branch;
use Modules\BranchSync\Services\HeadOffice;
use Modules\Catalog\Contracts\CatalogExchange;
use Modules\Catalog\Contracts\ProductCatalog;

/** What branch servers call on head office (/api/v1/hq/*), signed with their branch token. */
class HeadOfficeApiController extends Controller
{
    private function branch(Request $request): Branch
    {
        return $request->attributes->get('branch');
    }

    public function hello(Request $request, ProductCatalog $catalog): JsonResponse
    {
        $data = $request->validate(['pending' => ['nullable', 'integer', 'min:0'], 'catalog_version' => ['nullable', 'integer', 'min:0']]);
        $branch = $this->branch($request);
        $branch->forceFill(array_filter(['pending' => $data['pending'] ?? null, 'catalog_version' => $data['catalog_version'] ?? null], fn ($v) => $v !== null))->save();

        return response()->json(['branch' => ['code' => $branch->code, 'name' => $branch->name], 'catalog_version' => $catalog->version()]);
    }

    public function orders(Request $request, HeadOffice $office): JsonResponse
    {
        $data = $request->validate([
            'orders' => ['required', 'array', 'max:50'],
            'orders.*.key' => ['required', 'string', 'max:64'],
            'orders.*.number' => ['required', 'string', 'max:64'],
            'orders.*.is_refund' => ['boolean'],
            'orders.*.total' => ['required', 'integer'],
            'orders.*.tax' => ['nullable', 'integer'],
            'orders.*.ordered_at' => ['required', 'date'],
            'orders.*.lines' => ['array'],
            'orders.*.lines.*.sku' => ['nullable', 'string', 'max:64'],
            'orders.*.lines.*.name' => ['required', 'string'],
            'orders.*.lines.*.quantity' => ['required', 'numeric'],
            'orders.*.lines.*.total' => ['required', 'integer'],
            'orders.*.payments' => ['array'],
            'orders.*.payments.*.name' => ['required', 'string', 'max:255'],
            'orders.*.payments.*.type' => ['nullable', 'string', 'max:32'],
            'orders.*.payments.*.amount' => ['required', 'integer'],
        ]);

        return response()->json(['results' => $office->receiveOrders($this->branch($request), $data['orders'])]);
    }

    public function stock(Request $request, HeadOffice $office): JsonResponse
    {
        $data = $request->validate([
            'items' => ['present', 'array', 'max:50000'],
            'items.*.sku' => ['required', 'string', 'max:64'],
            'items.*.name' => ['required', 'string'],
            'items.*.quantity' => ['required', 'numeric'],
        ]);
        $office->receiveStock($this->branch($request), $data['items']);

        return response()->json(['ok' => true]);
    }

    public function catalog(CatalogExchange $exchange): JsonResponse
    {
        return response()->json($exchange->export());
    }
}
