<?php

namespace App\Http\Controllers\Vendor;

use App\Core\Audit\Audit;
use App\Core\Subscription\SubscriptionCode;
use App\Http\Controllers\Controller;
use App\Models\ShopSignup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The vendor's list of shops: sign-ups to follow up, and subscription codes to issue and send. */
class ShopController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless(config('subscription.vendor'), 404);
        $status = in_array($request->query('status'), ShopSignup::STATUSES, true) ? $request->query('status') : null;
        $search = trim((string) $request->query('search', ''));
        $shops = ShopSignup::query()
            ->when($status, fn ($q, $s) => $q->where('status', $s))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('shop', 'like', "%$search%")->orWhere('owner', 'like', "%$search%")->orWhere('phone', 'like', "%$search%")))
            ->latest()->paginate(30)->withQueryString()
            ->through(fn (ShopSignup $s) => $s->toArray() + [
                'whatsapp' => $s->whatsapp(),
                'send_code' => $s->code ? $s->whatsapp(__('Your Nuqta POS subscription code:')."\n".$s->code) : null,
                'created' => $s->created_at?->timezone(config('pos.timezone'))->format('Y-m-d H:i'),
            ]);

        return Inertia::render('Vendor/Shops', [
            'shops' => $shops,
            'filters' => ['status' => $status, 'search' => $search],
            'counts' => ShopSignup::selectRaw('status, COUNT(*) n')->groupBy('status')->pluck('n', 'status'),
            'plans' => array_keys(config('subscription.plans')),
            'canIssue' => (bool) config('subscription.private_key'),
        ]);
    }

    public function update(Request $request, ShopSignup $shop): RedirectResponse
    {
        abort_unless(config('subscription.vendor'), 404);
        $data = $request->validate([
            'status' => ['required', Rule::in(ShopSignup::STATUSES)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $shop->update($data);

        return back();
    }

    public function issue(Request $request, ShopSignup $shop): RedirectResponse
    {
        abort_unless(config('subscription.vendor'), 404);
        abort_unless(config('subscription.private_key'), 422, __('Set SUBSCRIPTION_PRIVATE_KEY on this server first.'));
        $data = $request->validate([
            'plan' => ['required', Rule::in(array_keys(config('subscription.plans')))],
            'months' => ['required', 'integer', 'min:1', 'max:36'],
            'registers' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);
        $from = $shop->code_until && $shop->code_until->isFuture() ? $shop->code_until->toImmutable() : now(config('pos.timezone'))->toImmutable();
        $until = $from->addMonthsNoOverflow((int) $data['months'])->toDateString();
        $code = SubscriptionCode::issue($shop->shop, $data['plan'], $until, isset($data['registers']) ? (int) $data['registers'] : null);

        $shop->update(['code' => $code, 'code_until' => $until, 'plan' => $data['plan'], 'status' => 'active']);
        Audit::log('subscription.issued', $shop, ['plan' => $data['plan'], 'until' => $until], $request->user()->id);

        return back()->with('success', __('Code issued until :date.', ['date' => $until]));
    }
}
