<?php

namespace Modules\Catalog\Http\Controllers;

use App\Core\Money\Money;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalog\Http\Requests\ProductRequest;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\Product;
use Modules\Catalog\Models\Tax;
use Modules\Catalog\Services\ProductWriter;

class ProductController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->only(['q', 'category', 'status']);

        $products = Product::query()
            ->with(['category:id,name', 'barcodes:id,product_id,barcode'])
            ->when($filters['q'] ?? null, fn ($q, $term) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$term}%")
                ->orWhere('name_alt', 'like', "%{$term}%")
                ->orWhere('sku', $term)
                ->orWhereHas('barcodes', fn ($b) => $b->where('barcode', $term))))
            ->when($filters['category'] ?? null, fn ($q, $c) => $q->where('category_id', $c))
            ->when(($filters['status'] ?? null) === 'inactive', fn ($q) => $q->where('is_active', false))
            ->when(($filters['status'] ?? null) === 'active', fn ($q) => $q->where('is_active', true))
            ->when(($filters['status'] ?? null) === 'sold_out', fn ($q) => $q->where('available', false))
            ->orderBy('name')
            ->paginate(30)
            ->withQueryString()
            ->through(fn (Product $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'name_alt' => $p->name_alt,
                'sku' => $p->sku,
                'barcode' => $p->barcodes->first()?->barcode,
                'category' => $p->category?->name,
                'type' => $p->type,
                'price' => $p->price,
                'cost' => $p->cost,
                'is_active' => $p->is_active,
                'available' => $p->available,
                'image' => $p->imageUrl(),
            ]);

        return Inertia::render('Catalog::Products/Index', [
            'products' => $products,
            'categories' => Category::orderBy('name')->get(['id', 'name']),
            'filters' => $filters,
        ]);
    }

    public function create(): Response
    {
        return $this->form(null);
    }

    public function edit(Product $product): Response
    {
        return $this->form($product->load(['taxes:id', 'barcodes', 'variants.barcodes', 'parent:id,name']));
    }

    public function store(ProductRequest $request, ProductWriter $writer): RedirectResponse
    {
        $product = $writer->save(null, $request->productData(), $request->input('tax_ids', []), $request->input('barcodes', []), $request->file('image'));

        return redirect()->route('admin.products.edit', $product)->with('success', __('Product saved.'));
    }

    public function update(ProductRequest $request, Product $product, ProductWriter $writer): RedirectResponse
    {
        $writer->save($product, $request->productData(), $request->input('tax_ids', []), $request->input('barcodes', []), $request->file('image'), $request->boolean('remove_image'));

        return back()->with('success', __('Product saved.'));
    }

    public function destroy(Product $product): RedirectResponse
    {
        $product->delete(); // soft delete: past orders still show it

        return redirect()->route('admin.products.index')->with('success', __('Product deleted.'));
    }

    private function form(?Product $product): Response
    {
        return Inertia::render('Catalog::Products/Form', [
            'product' => $product ? [
                ...$product->only(['id', 'name', 'name_alt', 'sku', 'category_id', 'type', 'uom', 'color', 'is_active', 'pos_visible', 'weighable']),
                'price' => Money::toMajor($product->price),
                'cost' => Money::toMajor($product->cost),
                'tax_ids' => $product->taxes->pluck('id'),
                'barcodes' => $product->barcodes->map(fn ($b) => ['barcode' => $b->barcode, 'quantity' => (string) (float) $b->quantity])->values(),
                'image' => $product->imageUrl(),
                'parent' => $product->parent?->only(['id', 'name']),
                'variant' => $product->variant,
                'variants' => $product->variants->map(fn (Product $v) => [
                    'id' => $v->id, 'variant' => $v->variant, 'sku' => $v->sku, 'price' => $v->price, 'barcode' => $v->barcodes->first()?->barcode,
                ])->values(),
            ] : null,
            'categories' => Category::orderBy('name')->get(['id', 'name']),
            'taxes' => Tax::orderBy('sequence')->get(['id', 'name', 'is_active']),
            'types' => Product::TYPES,
            'uoms' => Product::UOMS,
        ]);
    }
}
