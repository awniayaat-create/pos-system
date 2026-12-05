<?php

namespace Modules\Catalog\Http\Controllers;

use App\Core\Money\Money;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Catalog\Models\Product;
use Modules\Catalog\Models\ProductBarcode;
use Modules\Catalog\Services\ProductWriter;

/** Sizes and colours: each variant is a product of its own under the one the cashier taps. */
class VariantController extends Controller
{
    public function store(Request $request, Product $product, ProductWriter $writer): RedirectResponse
    {
        abort_if($product->parent_id !== null, 422, __('A variant cannot have variants.'));
        $data = $request->validate([
            'variant' => ['required', 'string', 'max:60', Rule::unique('products')->where('parent_id', $product->id)->whereNull('deleted_at')],
            'sku' => ['nullable', 'string', 'max:64', Rule::unique('products')],
            'barcode' => ['nullable', 'string', 'max:64', function ($attr, $value, $fail) {
                if (ProductBarcode::where('barcode', $value)->exists()) {
                    $fail(__('This barcode belongs to another product.'));
                }
            }],
            'price' => ['nullable', 'numeric', 'min:0'],
        ]);
        $product->load('taxes:id');
        $writer->save(null, [
            ...$product->only(['name_alt', 'category_id', 'type', 'uom', 'cost', 'color', 'is_active', 'weighable']),
            'parent_id' => $product->id, 'variant' => $data['variant'], 'name' => $product->name.' - '.$data['variant'],
            'sku' => $data['sku'] ?? null, 'price' => isset($data['price']) ? Money::fromMajor((string) $data['price']) : $product->price,
            'pos_visible' => true,
        ], $product->taxes->pluck('id')->all(), $data['barcode'] ?? null ? [['barcode' => $data['barcode'], 'quantity' => 1]] : []);
        $product->touch();

        return back()->with('success', __('Variant added.'));
    }
}
