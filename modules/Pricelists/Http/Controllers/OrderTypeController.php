<?php

namespace Modules\Pricelists\Http\Controllers;

use App\Core\Audit\Audit;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Pricelists\Actions\SaveOrderType;
use Modules\Pricelists\Models\OrderType;

class OrderTypeController extends Controller
{
    public function store(Request $request, SaveOrderType $save): RedirectResponse
    {
        $save($this->validated($request));

        return back()->with('success', __('Order type saved.'));
    }

    public function update(Request $request, OrderType $orderType, SaveOrderType $save): RedirectResponse
    {
        $save($this->validated($request), $orderType);

        return back()->with('success', __('Order type saved.'));
    }

    public function destroy(OrderType $orderType): RedirectResponse
    {
        Audit::log('order_type.deleted', $orderType, $orderType->toPos());
        $orderType->delete();

        return back()->with('success', __('Order type deleted.'));
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'icon' => ['nullable', Rule::in(['utensils', 'shopping-bag', 'bike', 'car', 'phone', 'store'])],
            'service_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'pricelist_id' => ['nullable', 'integer', 'exists:pricelists,id'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'is_default' => ['boolean'],
            'is_active' => ['boolean'],
        ]);

        return [
            'name' => $data['name'],
            'icon' => $data['icon'] ?? null,
            'service_percent' => $data['service_percent'] ?? 0,
            'pricelist_id' => $data['pricelist_id'] ?? null,
            'sort' => $data['sort'] ?? 0,
            'is_default' => (bool) ($data['is_default'] ?? false),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ];
    }
}
