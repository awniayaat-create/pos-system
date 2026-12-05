<?php

namespace Modules\Catalog\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Catalog\Models\Product;

/** Sold out ("86") and back in: from the cashier screen, the waiter app or the back office. */
class AvailabilityController extends Controller
{
    public function __invoke(Request $request, Product $product, ProductCatalog $catalog): JsonResponse|RedirectResponse
    {
        $data = $request->validate(['available' => ['required', 'boolean']]);
        $catalog->setAvailable($product->id, (bool) $data['available'], $request->user()->id);

        if ($request->expectsJson()) {
            return response()->json(['product' => $catalog->find($product->id)->toArray()]);
        }

        return back()->with('success', $data['available'] ? __('Back on sale.') : __('Marked sold out everywhere.'));
    }
}
