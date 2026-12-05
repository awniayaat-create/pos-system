<?php

namespace Modules\Catalog\Http\Requests;

use App\Core\Money\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Catalog\Models\Product;
use Modules\Catalog\Models\ProductBarcode;

class ProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->hasPermission('products.edit');
    }

    public function rules(): array
    {
        $product = $this->route('product');

        return [
            'name' => ['required', 'string', 'max:190'],
            'name_alt' => ['nullable', 'string', 'max:190'],
            'sku' => ['nullable', 'string', 'max:64', Rule::unique('products')->ignore($product)],
            'category_id' => ['nullable', 'exists:product_categories,id'],
            'type' => ['required', Rule::in(Product::TYPES)],
            'uom' => ['required', Rule::in(Product::UOMS)],
            'price' => ['required', 'regex:/^\d+(\.\d+)?$/'],
            'cost' => ['nullable', 'regex:/^\d+(\.\d+)?$/'],
            'color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'is_active' => ['boolean'],
            'pos_visible' => ['boolean'],
            'weighable' => ['boolean'],
            'tax_ids' => ['array'],
            'tax_ids.*' => ['integer', 'exists:taxes,id'],
            'barcodes' => ['array'],
            'barcodes.*.barcode' => ['required', 'string', 'max:64', 'distinct'],
            'barcodes.*.quantity' => ['nullable', 'numeric', 'gt:0'],
            'image' => ['nullable', 'image', 'max:4096'],
            'remove_image' => ['boolean'],
        ];
    }

    public function withValidator($validator): void
    {
        // Each barcode must be unique across products.
        $validator->after(function ($validator) {
            $product = $this->route('product');
            foreach ($this->input('barcodes', []) as $i => $row) {
                $taken = ProductBarcode::where('barcode', $row['barcode'] ?? '')
                    ->when($product, fn ($q) => $q->where('product_id', '!=', $product->id))
                    ->exists();
                if ($taken) {
                    $validator->errors()->add("barcodes.{$i}.barcode", __('This barcode belongs to another product.'));
                }
            }
        });
    }

    /** @return array<string, mixed> product attributes, prices in minor units */
    public function productData(): array
    {
        $data = $this->safe()->only(['name', 'name_alt', 'sku', 'category_id', 'type', 'uom', 'color', 'is_active', 'pos_visible', 'weighable']);
        $data['price'] = Money::fromMajor($this->input('price'));
        $data['cost'] = Money::fromMajor($this->input('cost') ?: '0');

        return $data;
    }
}
