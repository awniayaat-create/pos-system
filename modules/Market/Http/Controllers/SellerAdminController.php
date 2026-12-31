<?php

namespace Modules\Market\Http\Controllers;

use App\Core\Audit\Audit;
use App\Core\Export\Xlsx;
use App\Core\Permissions\Roles;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Market\Actions\ApplyChange;
use Modules\Market\Actions\ImportMenu;
use Modules\Market\Actions\MakePartner;
use Modules\Market\Actions\OpenStore;
use Modules\Market\Models\Change;
use Modules\Market\Models\Store;
use Modules\Market\Models\StoreLink;
use Modules\Market\Services\AccessCodes;
use Modules\Market\Services\Dues;
use Modules\Market\Services\SellerMenu;
use Modules\Market\Services\StoreLinks;
use Modules\Market\Support\MarketRejected;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** The management's side of outside sellers: approve what they enter, open their store, keep their account. */
class SellerAdminController extends Controller
{
    public function __construct(private SellerMenu $menu, private Dues $dues) {}

    public function index(): Response
    {
        $balances = $this->dues->balances();
        $stores = Store::with('users:id,name,email,role')->where('is_partner', true)->orderByRaw('open_requested_at is null')->orderBy('sort')->orderBy('id')->get();
        $waiting = SellerMenu::waiting($stores);
        $links = StoreLink::whereIn('store_id', $stores->pluck('id'))->get()->keyBy('store_id');

        return Inertia::render('Market::Sellers', [
            'changes' => $this->changes(),
            'sellers' => $stores->map(fn (Store $s) => $s->only(['id', 'name', 'kind', 'phone', 'is_active', 'auto_approve', 'commission']) + [
                'logo' => $s->logoUrl(), 'items' => count($this->menu->live($s)), 'waiting' => $waiting[$s->id]['pending'], 'balance' => $balances[$s->id] ?? 0, 'open_requested' => $s->open_requested_at !== null, 'has_place' => $s->lat !== null,
                'link' => ($l = $links->get($s->id)) ? ['linked' => $l->installation !== null, 'seen_at' => $l->seen_at?->toIso8601String(), 'quiet' => $l->seen_at === null || $l->seen_at->lt(now()->subMinutes(5))] : null,
                'people' => $s->users->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'phone' => AccessCodes::phoneOf($u), 'coded' => $u->role === Roles::SELLER && AccessCodes::phoneOf($u) !== null])->values(),
            ]),
            'others' => Store::where('is_partner', false)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** One seller's account for a month. */
    public function show(Request $request, Store $store): JsonResponse
    {
        return response()->json($this->dues->statement($store, $request->validate(['month' => ['nullable', 'date_format:Y-m']])['month'] ?? null));
    }

    public function update(Request $request, Store $store, MakePartner $partner): RedirectResponse
    {
        $data = $request->validate(['commission' => ['required', 'numeric', 'between:0,90'], 'auto_approve' => ['boolean']]);
        if (! $store->is_partner) {
            $partner($store);
        }
        $store->update($data);
        Audit::log('market_store.seller_terms', $store, $data);

        return back()->with('success', __('Saved.'));
    }

    /** What was looked at, by its number: anything the seller changed since stays waiting. */
    public function approve(Request $request, ApplyChange $apply): RedirectResponse
    {
        $rows = $request->validate(['changes' => ['required', 'array', 'max:500'], 'changes.*.id' => ['required', 'integer'], 'changes.*.rev' => ['required', 'integer']])['changes'];
        $moved = 0;
        foreach ($rows as $row) {
            try {
                ($change = Change::find($row['id'])) ? $apply($change, $row['rev'], $request->user()->id) : $moved++;
            } catch (MarketRejected) {
                $moved++;
            }
        }

        return $moved ? back()->with('error', __('The seller changed :count of them meanwhile: look at them again.', ['count' => $moved])) : back()->with('success', __('Approved: customers see it now.'));
    }

    public function reject(Request $request, Change $change): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:200'], 'rev' => ['required', 'integer']]);
        $done = Change::whereKey($change->id)->where('state', 'pending')->where('rev', $data['rev'])->update(['state' => 'rejected', 'reason' => $data['reason'], 'decided_by' => $request->user()->id, 'decided_at' => now(), 'updated_at' => now()]);
        if (! $done) {
            return back()->with('error', __('The seller changed this meanwhile: look at it again.'));
        }
        Audit::log('market_change.rejected', $change, ['name' => $change->data['name'] ?? null, 'reason' => $data['reason']]);

        return back()->with('success', __('Sent back to the seller.'));
    }

    public function open(Store $store, OpenStore $open): RedirectResponse
    {
        $open($store);

        return back()->with('success', __('The store is open in the app.'));
    }

    public function dues(Request $request, Store $store): RedirectResponse
    {
        abort_unless($store->is_partner, 404);
        $data = $request->validate([
            'kind' => ['required', Rule::in(['payment', 'correction'])],
            'amount' => ['required', 'integer', 'not_in:0', 'between:-1000000000,1000000000'],
            'note' => ['nullable', 'required_if:kind,correction', 'string', 'max:200'],
        ]);
        $this->dues->record($store, $data['kind'], (int) $data['amount'], $data['note'] ?? null, $request->user()->id);

        return back()->with('success', __('Written in the seller\'s account.'));
    }

    public function statement(Request $request, Store $store): HttpResponse
    {
        $s = $this->dues->statement($store, $request->validate(['month' => ['nullable', 'date_format:Y-m']])['month'] ?? null);
        $kinds = ['sale' => __('The order'), 'payment' => __('Paid to the store'), 'correction' => __('Correction')];
        $zone = (string) config('pos.timezone');
        $rows = array_map(fn ($r) => [now()->parse($r['at'])->timezone($zone)->format('Y-m-d H:i'), $kinds[$r['kind']], $r['number'], $r['sales'], $r['commission'], $r['amount'], $r['cash_at_store'] ? __('Paid at the store') : $r['note']], $s['rows']->all());

        return (new Xlsx(rtl: app()->getLocale() !== 'en'))
            ->sheet($store->name, [__('Date'), __('Kind'), __('Number'), __('Sales'), __('Commission'), __('For the store'), __('Notes')], [...$rows, [], [__('Owed to the store'), null, null, null, null, $s['balance']]])
            ->download("statement-{$store->id}-{$s['month']}.xlsx");
    }

    /** The management's own file needs no approval of its own. */
    public function import(Request $request, Store $store, ImportMenu $import): JsonResponse
    {
        abort_unless($store->is_partner, 404);
        $data = $request->validate(['file' => ['required', 'file', 'max:5120'], 'save' => ['nullable', 'boolean']]);

        return response()->json($import($store, $request->user()->id, $request->file('file')->getRealPath(), (bool) ($data['save'] ?? false), approved: true));
    }

    /** A new code for someone who forgot their password. */
    public function access(Store $store, User $user, AccessCodes $access): JsonResponse
    {
        abort_unless($store->users()->whereKey($user->id)->exists(), 404);

        return response()->json(['access' => $access->handOver($user)])->header('Cache-Control', 'no-store');
    }

    /** The code that links the store's own Nuqta, shown once. */
    public function link(Request $request, Store $store, StoreLinks $links): JsonResponse
    {
        abort_unless($store->is_partner, 404);

        return response()->json(['code' => $links->issue($store, $request->user()->id)])->header('Cache-Control', 'no-store');
    }

    public function unlink(Request $request, Store $store, StoreLinks $links): RedirectResponse
    {
        $links->remove($store, $request->user()->id);

        return back()->with('success', __('The store is no longer linked: its menu stays as it is.'));
    }

    /** @return list<array> the oldest first, each beside what customers see now */
    private function changes(): array
    {
        $rows = Change::with('store')->where('state', 'pending')->orderBy('id')->limit(300)->get();
        $live = [];

        return $rows->map(function (Change $c) use (&$live) {
            $store = $c->store;
            $live[$store->id] ??= $this->menu->live($store);
            $now = match ($c->kind) {
                'item' => $live[$store->id][$c->target_id] ?? null,
                'section' => ['name' => array_search($c->target_id, $this->menu->sections($store), true) ?: null],
                'store' => array_intersect_key($store->only(['name', 'description', 'address', 'lat', 'lng', 'tags']), $c->data) + ['logo' => $store->logoUrl(), 'cover' => $store->coverUrl()],
            };
            $wants = $c->kind === 'item' ? $this->menu->wants($c) : ['logo' => $c->photoUrl('logo'), 'cover' => $c->photoUrl('cover')] + $c->data;

            return ['id' => $c->id, 'rev' => $c->rev, 'kind' => $c->kind, 'store_id' => $store->id, 'store' => $store->name, 'now' => $now, 'wants' => $wants, 'at' => $c->updated_at->timezone((string) config('pos.timezone'))->format('Y-m-d H:i')];
        })->all();
    }
}
