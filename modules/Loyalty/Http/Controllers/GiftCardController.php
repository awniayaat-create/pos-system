<?php

namespace Modules\Loyalty\Http\Controllers;

use App\Core\Audit\Audit;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Customers\Contracts\CustomerDirectory;
use Modules\Loyalty\Models\GiftCard;
use Modules\Loyalty\Services\GiftCards;

/** Gift cards: issue, look up, switch off, correct a balance. */
class GiftCardController extends Controller
{
    public function index(Request $request, CustomerDirectory $customers): Response
    {
        $q = GiftCard::normalize($request->query('q', ''));
        $state = $request->query('state', 'active');
        $cards = GiftCard::query()
            ->when($q !== '', fn ($w) => $w->where('code', 'like', "%{$q}%"))
            ->when($state === 'active', fn ($w) => $w->where('is_active', true)->where('balance', '>', 0))
            ->when($state === 'used', fn ($w) => $w->where(fn ($w) => $w->where('is_active', false)->orWhere('balance', '<=', 0)))
            ->orderByDesc('id')->paginate(30)->withQueryString();
        $names = $customers->findMany($cards->pluck('customer_id')->filter()->all());

        return Inertia::render('Loyalty::GiftCards', [
            'cards' => $cards->through(fn (GiftCard $c) => [
                'id' => $c->id, 'code' => $c->code, 'initial_amount' => $c->initial_amount, 'balance' => $c->balance,
                'customer' => $c->customer_id ? ($names[$c->customer_id]->name ?? null) : null, 'customer_id' => $c->customer_id,
                'expires_on' => $c->expires_on?->toDateString(), 'is_active' => $c->is_active, 'note' => $c->note,
                'problem' => $c->problem(), 'created_at' => $c->created_at?->toDateString(),
            ]),
            'filters' => ['q' => $q, 'state' => $state],
            'totals' => ['outstanding' => (int) GiftCard::where('is_active', true)->where('balance', '>', 0)->sum('balance')],
            'canIssue' => $request->user()->hasPermission('giftcards.issue'),
        ]);
    }

    public function store(Request $request, GiftCards $cards): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:1'],
            'code' => ['nullable', 'string', 'max:32', 'regex:/^[A-Za-z0-9 -]{4,32}$/'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'expires_on' => ['nullable', 'date', 'after:today'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        if (! empty($data['code']) && $cards->find($data['code'])) {
            return back()->withErrors(['code' => __('A gift card with this code exists.')]);
        }
        $card = $cards->issue($data['amount'], $request->user()->id, $data);

        return back()->with('success', __('Gift card :code issued.', ['code' => $card->code]));
    }

    public function show(GiftCard $card): JsonResponse
    {
        return response()->json(['card' => $card->toPos(), 'moves' => $card->moves()->orderByDesc('id')->limit(100)->get()
            ->map(fn ($m) => ['id' => $m->id, 'amount' => $m->amount, 'reason' => $m->reason, 'note' => $m->note, 'order_id' => $m->pos_order_id, 'at' => $m->created_at?->toIso8601String()])]);
    }

    public function update(Request $request, GiftCard $card): RedirectResponse
    {
        $data = $request->validate(['is_active' => ['required', 'boolean'], 'expires_on' => ['nullable', 'date'], 'note' => ['nullable', 'string', 'max:255']]);
        $card->update($data);
        Audit::log('giftcard.updated', null, ['code' => $card->code] + $data);

        return back()->with('success', __('Saved.'));
    }

    public function adjust(Request $request, GiftCard $card, GiftCards $cards): RedirectResponse
    {
        $data = $request->validate(['amount' => ['required', 'integer', 'not_in:0'], 'note' => ['required', 'string', 'max:255']]);
        if ($card->balance + $data['amount'] < 0) {
            return back()->withErrors(['amount' => __('The balance cannot go below zero.')]);
        }
        $cards->move($card, $data['amount'], 'adjust', null, $request->user()->id, $data['note']);
        Audit::log('giftcard.adjusted', null, ['code' => $card->code] + $data);

        return back()->with('success', __('Balance updated.'));
    }
}
