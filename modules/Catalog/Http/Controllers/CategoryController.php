<?php

namespace Modules\Catalog\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalog\Models\Category;

class CategoryController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Catalog::Categories/Index', [
            'categories' => Category::withCount('products')->with('parent:id,name')->orderBy('sort')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Category::create($this->validated($request));

        return back()->with('success', __('Category saved.'));
    }

    public function update(Request $request, Category $category): RedirectResponse
    {
        $data = $this->validated($request);
        abort_if(($data['parent_id'] ?? null) == $category->id, 422);
        $category->update($data);

        return back()->with('success', __('Category saved.'));
    }

    public function destroy(Category $category): RedirectResponse
    {
        $category->delete(); // products keep existing without a category

        return back()->with('success', __('Category deleted.'));
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'name_alt' => ['nullable', 'string', 'max:120'],
            'parent_id' => ['nullable', 'exists:product_categories,id'],
            'color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'sort' => ['nullable', 'integer', 'min:0'],
            'pos_visible' => ['boolean'],
        ]);
    }
}
