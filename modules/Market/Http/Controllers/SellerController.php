<?php

namespace Modules\Market\Http\Controllers;

use App\Core\Audit\Audit;
use App\Core\Export\Xlsx;
use App\Core\Photos\PhotoStore;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Catalog\Contracts\ProductEditor;
use Modules\Market\Actions\ImportMenu;
use Modules\Market\Actions\SubmitChange;
use Modules\Market\Models\Store;
use Modules\Market\Services\Dues;
use Modules\Market\Services\SellerMenu;
use Modules\Market\Services\StoreLinks;
use Symfony\Component\HttpFoundation\Response;

/** "My menu" in the partners' app: an outside seller fills in their own store, and only theirs. */
class SellerController extends Controller
{
    public function __construct(private SellerMenu $menu, private SubmitChange $submit, private PhotoStore $photos) {}

    public function show(Request $request, int $store): JsonResponse
    {
        return $this->answer($this->own($request, $store));
    }

    public function saveItem(Request $request, int $store): JsonResponse
    {
        $row = $this->byHand($request, $store);
        $this->decode($request, ['sizes']);
        $data = $request->validate([
            'product_id' => ['nullable', 'integer'],
            'change_id' => ['nullable', 'integer', 'prohibits:product_id'],
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:300'],
            'section' => ['required', 'string', 'max:40'],
            'price' => ['required_without:sizes', 'nullable', 'integer', 'between:1,100000000'],
            'sizes' => ['nullable', 'array', 'max:12'],
            'sizes.*.name' => ['required', 'string', 'max:40', 'distinct'],
            'sizes.*.price' => ['required', 'integer', 'between:1,100000000'],
        ]);
        $photo = $request->validate(['photo' => ['nullable', 'image', 'max:8192']])['photo'] ?? null;
        $data['sizes'] = array_map(fn ($s) => ['name' => trim($s['name']), 'price' => (int) $s['price']], $data['sizes'] ?? []);
        $data['price'] = (int) ($data['price'] ?? 0);
        if ($photo) {
            $data['photo'] = $this->photos->put($photo, 'products', $row->name.' · '.$data['name']);
        }
        $this->submit->item($row, $request->user()->id, $data, $data['product_id'] ?? null, $data['change_id'] ?? null);

        return $this->answer($row->refresh());
    }

    /** Taking something off the menu needs nobody's approval. */
    public function destroyItem(Request $request, int $store, int $product, ProductEditor $catalog): JsonResponse
    {
        $row = $this->byHand($request, $store);
        abort_unless(isset($this->menu->live($row)[$product]), 404);
        $row->changes()->open()->where('kind', 'item')->where('target_id', $product)->get()->each->discard();
        $catalog->deleteProduct($product);

        return $this->answer($row);
    }

    public function destroyChange(Request $request, int $store, int $change): JsonResponse
    {
        $row = $this->byHand($request, $store);
        $row->changes()->open()->findOrFail($change)->discard();

        return $this->answer($row);
    }

    public function renameSection(Request $request, int $store, int $category): JsonResponse
    {
        $row = $this->byHand($request, $store);
        $this->submit->section($row, $request->user()->id, $category, $request->validate(['name' => ['required', 'string', 'max:40']])['name']);

        return $this->answer($row);
    }

    /** Words, photos and the place wait for approval; the phone, the hours and the time to prepare count at once. */
    public function saveDetails(Request $request, int $store): JsonResponse
    {
        $row = $this->own($request, $store);
        $this->decode($request, ['hours', 'tags']);
        $now = $request->validate([
            'phone' => ['sometimes', 'required', 'string', 'regex:/^[0-9+ ]{7,20}$/'],
            'hours' => ['sometimes', 'nullable', 'array', 'size:7'],
            'hours.*' => ['nullable', 'array', 'size:2'],
            'hours.*.*' => ['date_format:H:i'],
            'prep_min' => ['sometimes', 'required', 'integer', 'between:1,600'],
            'prep_max' => ['required_with:prep_min', 'integer', 'gte:prep_min', 'max:600'],
            'min_order' => ['sometimes', 'required', 'integer', 'between:0,1000000'],
        ]);
        $later = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:80'],
            'description' => ['sometimes', 'nullable', 'string', 'max:300'],
            'address' => ['sometimes', 'nullable', 'string', 'max:300'],
            'lat' => ['sometimes', 'required', 'required_with:lng', 'numeric', 'between:-90,90'],
            'lng' => ['sometimes', 'required', 'required_with:lat', 'numeric', 'between:-180,180'],
            'tags' => ['sometimes', 'nullable', 'array', 'max:8'],
            'tags.*' => ['string', 'max:30'],
        ]);
        $files = $request->validate(['logo' => ['sometimes', 'image', 'max:8192'], 'cover' => ['sometimes', 'image', 'max:8192']]);
        if (array_key_exists('hours', $now)) {
            $hours = $now['hours'] ?? [];
            ksort($hours); // closed days come last out of the validator
            $now['hours'] = array_filter($hours) ? array_values($hours) : null;
        }
        if ($now) {
            $row->update($now);
            Audit::log('market_store.updated', $row, ['name' => $row->name, 'fields' => array_keys($now)]);
        }
        foreach (['lat', 'lng'] as $key) {
            if (isset($later[$key])) {
                $later[$key] = (float) $later[$key];
            }
        }
        $said = array_keys($later);
        $later = array_filter($later, fn ($v, $k) => $v != $row->{$k}, ARRAY_FILTER_USE_BOTH);
        if (isset($later['lat']) || isset($later['lng'])) {
            $later += ['lat' => (float) $request->input('lat'), 'lng' => (float) $request->input('lng')];
        }
        foreach ($files as $key => $file) {
            $later[$key] = $this->photos->put($file, 'market', $row->name.' · '.$key, $key === 'cover' ? 1600 : 600);
        }
        $this->submit->details($row, $request->user()->id, $later, array_values(array_diff($said, array_keys($later))));

        return $this->answer($row->refresh());
    }

    public function import(Request $request, int $store, ImportMenu $import): JsonResponse
    {
        $row = $this->byHand($request, $store);
        $data = $request->validate(['file' => ['required', 'file', 'max:5120'], 'save' => ['nullable', 'boolean']]);

        return response()->json($import($row, $request->user()->id, $request->file('file')->getRealPath(), (bool) ($data['save'] ?? false)));
    }

    public function requestOpen(Request $request, int $store): JsonResponse
    {
        $row = $this->own($request, $store);
        $missing = array_filter($this->menu->toApp($row)['steps'], fn ($done, $step) => ! $done && $step !== 'hours', ARRAY_FILTER_USE_BOTH);
        abort_if($missing !== [], 422, __('Something is still missing before the store can open.'));
        if (! $row->is_active && ! $row->open_requested_at) {
            $row->update(['open_requested_at' => now()]);
            Audit::log('market_store.open_requested', $row, ['name' => $row->name]);
        }

        return $this->answer($row);
    }

    public function dues(Request $request, int $store, Dues $dues): JsonResponse
    {
        $row = $this->own($request, $store);

        return response()->json($dues->statement($row, $request->validate(['month' => ['nullable', 'date_format:Y-m']])['month'] ?? null));
    }

    /** The empty Excel file to fill in. */
    public function template(): Response
    {
        [$head, $rows] = ImportMenu::template();

        return (new Xlsx(rtl: true))->sheet('القائمة', $head, $rows)->download('wameed-menu.xlsx');
    }

    /** Only a store this person runs, and only one that keeps its own menu. */
    private function own(Request $request, int $store): Store
    {
        return Store::runBy($request->user())->where('is_partner', true)->findOrFail($store);
    }

    /** A linked store's items come from its own tills: changed here they would be changed back. */
    private function byHand(Request $request, int $store): Store
    {
        $row = $this->own($request, $store);
        abort_if(StoreLinks::linked($row), 422, __('This menu comes from the store\'s Nuqta: change it there and it changes here by itself.'));

        return $row;
    }

    private function answer(Store $store): JsonResponse
    {
        // A fresh reading: the menu above was read before the change.
        return response()->json($this->menu->toApp($store));
    }

    /** Forms with a photo carry lists as JSON text. */
    private function decode(Request $request, array $keys): void
    {
        foreach ($keys as $key) {
            if (is_string($text = $request->input($key))) {
                $request->merge([$key => json_decode($text, true)]);
            }
        }
    }
}
