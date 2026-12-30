<?php

namespace Modules\Market\Http\Controllers;

use App\Core\Audit\Audit;
use App\Core\Photos\PhotoStore;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Market\Models\Account;
use Modules\Market\Models\Application;
use Modules\Market\Models\Banner;
use Modules\Market\Models\Change;
use Modules\Market\Models\Coupon;
use Modules\Market\Models\Due;
use Modules\Market\Models\MarketOrder;
use Modules\Market\Models\Problem;
use Modules\Market\Models\Store;
use Modules\Market\Models\Worker;
use Modules\Market\Services\StoreMenu;

/** Back office of the delivery app: its stores, banners and codes. */
class AdminController extends Controller
{
    /** The app's own icons (mobile/delivery/assets/icons). */
    public const ART = ['burger', 'pizza', 'wrap', 'kebab', 'chicken', 'rice', 'salad', 'fries', 'sandwich', 'pasta', 'soup', 'fish', 'egg', 'bread', 'cake', 'donut', 'icecream', 'cookie', 'chocolate', 'coffee', 'tea', 'juice', 'soda', 'water', 'milk', 'fruit', 'vegetables', 'basket', 'medicine', 'gift', 'scooter', 'package', 'castle'];

    public function index(ProductCatalog $catalog): Response
    {
        return Inertia::render('Market::Index', [
            'stores' => Store::with('users:id')->orderBy('sort')->orderBy('id')->get()->map(fn (Store $s) => $s->only([
                'id', 'name', 'kind', 'tags', 'description', 'art', 'color', 'phone', 'address', 'lat', 'lng', 'category_ids', 'hours', 'is_active', 'is_featured',
                'min_order', 'delivery_fee', 'base_km', 'fee_per_km', 'max_km', 'free_over', 'prep_min', 'prep_max', 'sort', 'offer_percent', 'offer_min', 'offer_max',
            ]) + ['logo' => $s->logoUrl(), 'cover' => $s->coverUrl(), 'open' => $s->isOpen(), 'rating' => $s->rating(), 'rating_count' => $s->rating_count, 'user_ids' => $s->users->pluck('id'), 'offer_ends_on' => $s->offer_ends_on?->toDateString()]),
            'banners' => Banner::orderBy('sort')->orderBy('id')->get()->map(fn (Banner $b) => $b->only(['id', 'title', 'subtitle', 'art', 'color', 'store_id', 'is_active', 'sort']) + ['image' => $b->imageUrl(), 'ends_on' => $b->ends_on?->toDateString()]),
            'coupons' => Coupon::whereNull('account_id')->withCount('orders')->latest('id')->get()->map(fn (Coupon $c) => $c->only(['id', 'code', 'title', 'gives', 'fee', 'percent', 'amount', 'min_order', 'store_id', 'max_uses', 'per_account', 'is_active', 'orders_count']) + ['ends_on' => $c->ends_on?->toDateString()]),
            'categories' => array_map(fn ($c) => ['id' => $c['id'], 'name' => $c['name']], $catalog->posCatalog()['categories']),
            'users' => User::where('is_active', true)->orderBy('name')->get(['id', 'name', 'role'])->filter(fn (User $u) => $u->hasPermission('market.store'))->values(),
            'art' => self::ART,
            'kinds' => Store::KINDS,
            'waiting' => Application::where('state', 'new')->count() + Worker::where('state', 'pending')->count() + Problem::where('state', 'new')->count(),
            'sellers' => Change::where('state', 'pending')->count() + Store::whereNotNull('open_requested_at')->count(),
            'stats' => ['customers' => Account::count(), 'orders' => MarketOrder::where('created_at', '>=', now((string) config('pos.timezone'))->startOfDay()->utc())->count()],
        ]);
    }

    public function saveStore(Request $request, ?Store $store = null): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'kind' => ['required', Rule::in(Store::KINDS)],
            'tags' => ['nullable', 'array', 'max:8'],
            'tags.*' => ['string', 'max:30'],
            'description' => ['nullable', 'string', 'max:300'],
            'art' => ['nullable', Rule::in(self::ART)],
            'color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:300'],
            'lat' => ['nullable', 'required_with:lng', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'required_with:lat', 'numeric', 'between:-180,180'],
            'category_ids' => ['nullable', 'array'],
            'category_ids.*' => ['integer'],
            'hours' => ['nullable', 'array', 'size:7'],
            'hours.*' => ['nullable', 'array', 'size:2'],
            'hours.*.*' => ['date_format:H:i'],
            'is_active' => ['boolean'],
            'is_featured' => ['boolean'],
            'min_order' => ['required', 'integer', 'min:0'],
            'delivery_fee' => ['required', 'integer', 'min:0'],
            'base_km' => ['required', 'numeric', 'between:0,100'],
            'fee_per_km' => ['required', 'integer', 'min:0'],
            'max_km' => ['nullable', 'numeric', 'between:0.5,500'],
            'free_over' => ['nullable', 'integer', 'min:0'],
            'prep_min' => ['required', 'integer', 'between:1,600'],
            'prep_max' => ['required', 'integer', 'gte:prep_min', 'max:600'],
            'sort' => ['nullable', 'integer', 'min:0'],
            'offer_percent' => ['nullable', 'integer', 'between:0,90'],
            'offer_min' => ['nullable', 'integer', 'min:0'],
            'offer_max' => ['nullable', 'integer', 'min:0'],
            'offer_ends_on' => ['nullable', 'date'],
            'user_ids' => ['nullable', 'array'],
            'user_ids.*' => ['integer', 'exists:users,id'],
        ]);
        $photos = $request->validate(['logo_file' => ['nullable', 'image', 'max:4096'], 'cover_file' => ['nullable', 'image', 'max:6144']]);
        $hours = $data['hours'] ?? [];
        ksort($hours); // closed days come last out of the validator
        // An empty list means the whole catalog; so does no opening hours for "always open".
        $data = ['category_ids' => ($data['category_ids'] ?? []) ?: null, 'hours' => array_filter($hours) ? array_values($hours) : null, 'sort' => $data['sort'] ?? 0,
            'offer_percent' => $data['offer_percent'] ?? 0, 'offer_min' => $data['offer_min'] ?? 0, 'offer_max' => $data['offer_max'] ?? 0] + $data;
        $users = $data['user_ids'] ?? [];
        unset($data['user_ids']);

        $store = $store ?? new Store;
        $created = ! $store->exists;
        $store->fill($data);
        if ($store->is_partner && $store->root_category_id) {
            // A seller's store always sells its own section, never the whole catalog.
            $store->category_ids = array_values(array_unique([$store->root_category_id, ...$store->category_ids ?? []]));
        }
        $this->photo($store, 'logo_path', $photos['logo_file'] ?? null);
        $this->photo($store, 'cover_path', $photos['cover_file'] ?? null);
        $store->save();
        $store->users()->sync($users);
        Audit::log($created ? 'market_store.created' : 'market_store.updated', $store, ['name' => $store->name]);

        return back()->with('success', __('Store saved.'));
    }

    public function destroyStore(Store $store): RedirectResponse
    {
        if (Due::where('store_id', $store->id)->exists()) {
            return back()->with('error', __('This store has an account with you: switch it off instead of deleting it.'));
        }
        Audit::log('market_store.deleted', $store, ['name' => $store->name]);
        $this->photo($store, 'logo_path', null, true);
        $this->photo($store, 'cover_path', null, true);
        $store->delete();

        return back()->with('success', __('Store deleted.'));
    }

    public function saveBanner(Request $request, ?Banner $banner = null): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:80'],
            'subtitle' => ['nullable', 'string', 'max:120'],
            'art' => ['nullable', Rule::in(self::ART)],
            'color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'store_id' => ['nullable', 'integer', 'exists:market_stores,id'],
            'ends_on' => ['nullable', 'date'],
            'is_active' => ['boolean'],
            'sort' => ['nullable', 'integer', 'min:0'],
        ]);
        $photo = $request->validate(['image_file' => ['nullable', 'image', 'max:6144']])['image_file'] ?? null;
        $banner = $banner ?? new Banner;
        $banner->fill(['sort' => $data['sort'] ?? 0] + $data);
        $this->photo($banner, 'image_path', $photo);
        $banner->save();

        return back()->with('success', __('Banner saved.'));
    }

    public function destroyBanner(Banner $banner): RedirectResponse
    {
        $this->photo($banner, 'image_path', null, true);
        $banner->delete();

        return back()->with('success', __('Banner deleted.'));
    }

    public function saveCoupon(Request $request, ?Coupon $coupon = null): RedirectResponse
    {
        $request->merge(['code' => mb_strtoupper(trim((string) $request->input('code')))]);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:24', 'regex:/^[A-Z0-9\-]+$/', Rule::unique('market_coupons', 'code')->ignore($coupon?->id)],
            'title' => ['required', 'string', 'max:80'],
            'gives' => ['sometimes', Rule::in(['delivery', 'food'])],
            'fee' => ['required', 'integer', 'min:0'],
            'percent' => ['sometimes', 'integer', 'between:0,90'],
            'amount' => $request->input('gives') === 'food' && ! $request->integer('percent') ? ['required', 'integer', 'min:1'] : ['sometimes', 'integer', 'min:0'],
            'min_order' => ['required', 'integer', 'min:0'],
            'store_id' => ['nullable', 'integer', 'exists:market_stores,id'],
            'max_uses' => ['nullable', 'integer', 'min:1'],
            'per_account' => ['required', 'integer', 'min:1'],
            'ends_on' => ['nullable', 'date'],
            'is_active' => ['boolean'],
        ]);
        $coupon = Coupon::updateOrCreate(['id' => $coupon?->id], $data);
        Audit::log('market_coupon.saved', $coupon, ['code' => $coupon->code]);

        return back()->with('success', __('Code saved.'));
    }

    public function destroyCoupon(Coupon $coupon): RedirectResponse
    {
        $coupon->delete();

        return back()->with('success', __('Code deleted.'));
    }

    /** The menu as the app shows it, to describe dishes and mark the popular ones. */
    public function menu(Store $store, StoreMenu $menu): Response
    {
        return Inertia::render('Market::Menu', ['store' => $store->only(['id', 'name']), 'sections' => $menu->sections($store), 'art' => self::ART]);
    }

    public function saveDetails(Request $request, int $product, ProductCatalog $catalog): RedirectResponse
    {
        abort_unless($catalog->find($product), 404);
        $data = $request->validate(['description' => ['nullable', 'string', 'max:300'], 'art' => ['nullable', Rule::in(self::ART)], 'is_popular' => ['boolean']]);
        DB::table('market_product_details')->updateOrInsert(['product_id' => $product], ['description' => $data['description'] ?? null, 'art' => $data['art'] ?? null, 'is_popular' => $data['is_popular'] ?? false]);

        return back()->with('success', __('Dish saved.'));
    }

    private function photo(Model $row, string $column, mixed $file, bool $remove = false): void
    {
        if (! $file && ! $remove) {
            return;
        }
        if ($row->{$column}) {
            Storage::disk('public')->delete($row->{$column});
        }
        $row->{$column} = $file ? app(PhotoStore::class)->put($file, 'market', $row->name ?? $row->title, 1600) : null;
    }
}
