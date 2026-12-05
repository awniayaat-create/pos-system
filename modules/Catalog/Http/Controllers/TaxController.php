<?php

namespace Modules\Catalog\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalog\Models\Tax;

class TaxController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Catalog::Taxes/Index', [
            'taxes' => Tax::orderBy('sequence')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Tax::create($this->validated($request));

        return back()->with('success', __('Tax saved.'));
    }

    public function update(Request $request, Tax $tax): RedirectResponse
    {
        $tax->update($this->validated($request));

        return back()->with('success', __('Tax saved.'));
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', 'in:percent,fixed'],
            'amount' => ['required', 'numeric', 'min:0', 'max:100000000'],
            'price_include' => ['boolean'],
            'sequence' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['boolean'],
        ]);
        // A fixed tax is added on top; only percentages can be included in the price.
        if ($data['type'] === 'fixed') {
            $data['price_include'] = false;
        }

        return $data;
    }
}
