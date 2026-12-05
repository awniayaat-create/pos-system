<?php

namespace Modules\Promotions\Http\Controllers;

use App\Core\Audit\Audit;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Promotions\Models\Promotion;

class PromotionController extends Controller
{
    public function index(ProductCatalog $catalog): Response
    {
        $pos = $catalog->posCatalog();

        return Inertia::render('Promotions::Index', [
            'promotions' => Promotion::orderByDesc('is_active')->orderByDesc('id')->get(),
            'products' => array_map(fn ($p) => ['id' => $p['id'], 'name' => $p['name']], $pos['products']),
            'categories' => array_map(fn ($c) => ['id' => $c['id'], 'name' => $c['name']], $pos['categories']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $promotion = Promotion::create($this->validated($request));
        Audit::log('promotion.created', $promotion, $promotion->toEngine());

        return back()->with('success', __('Promotion saved.'));
    }

    public function update(Request $request, Promotion $promotion): RedirectResponse
    {
        $promotion->update($this->validated($request));
        Audit::log('promotion.updated', $promotion, $promotion->toEngine());

        return back()->with('success', __('Promotion saved.'));
    }

    public function destroy(Promotion $promotion): RedirectResponse
    {
        Audit::log('promotion.deleted', $promotion, $promotion->toEngine());
        $promotion->delete();

        return back()->with('success', __('Promotion deleted.'));
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in(['percent', 'buy_x_get_y'])],
            'applies_to' => ['required', Rule::in(['all', 'product', 'category'])],
            'product_ids' => ['array', 'required_if:applies_to,product'],
            'product_ids.*' => ['integer'],
            'category_ids' => ['array', 'required_if:applies_to,category'],
            'category_ids.*' => ['integer'],
            'percent' => ['required_if:type,percent', 'nullable', 'numeric', 'min:0', 'max:100'],
            'min_qty' => ['nullable', 'numeric', 'min:0'],
            'buy_qty' => ['required_if:type,buy_x_get_y', 'nullable', 'integer', 'min:1'],
            'free_qty' => ['required_if:type,buy_x_get_y', 'nullable', 'integer', 'min:1'],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'weekdays' => ['nullable', 'array'],
            'weekdays.*' => ['integer', 'between:0,6'],
            'time_from' => ['nullable', 'date_format:H:i', 'required_with:time_to'],
            'time_to' => ['nullable', 'date_format:H:i', 'required_with:time_from'],
            'is_active' => ['boolean'],
        ]);

        return [
            'name' => $data['name'],
            'type' => $data['type'],
            'applies_to' => $data['applies_to'],
            'product_ids' => $data['applies_to'] === 'product' ? array_values(array_map('intval', $data['product_ids'] ?? [])) : null,
            'category_ids' => $data['applies_to'] === 'category' ? array_values(array_map('intval', $data['category_ids'] ?? [])) : null,
            'percent' => $data['type'] === 'percent' ? $data['percent'] : 0,
            'min_qty' => $data['min_qty'] ?? 0,
            'buy_qty' => $data['type'] === 'buy_x_get_y' ? $data['buy_qty'] : 0,
            'free_qty' => $data['type'] === 'buy_x_get_y' ? $data['free_qty'] : 0,
            'starts_on' => $data['starts_on'] ?? null,
            'ends_on' => $data['ends_on'] ?? null,
            'weekdays' => ! empty($data['weekdays']) ? array_values(array_map('intval', $data['weekdays'])) : null,
            'time_from' => $data['time_from'] ?? null,
            'time_to' => $data['time_to'] ?? null,
            'is_active' => (bool) ($data['is_active'] ?? true),
        ];
    }
}
