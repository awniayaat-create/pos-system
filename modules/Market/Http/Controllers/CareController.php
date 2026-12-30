<?php

namespace Modules\Market\Http\Controllers;

use App\Http\Controllers\Controller;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Channels\Contracts\ChannelOrders;
use Modules\Market\Actions\ReportProblem;
use Modules\Market\Actions\SaveRepeat;
use Modules\Market\Http\Middleware\AuthenticateAccount;
use Modules\Market\Models\Account;
use Modules\Market\Models\MarketOrder;
use Modules\Market\Models\Problem;
use Modules\Market\Models\Repeat;
use Modules\Market\Services\AppServices;
use Modules\Market\Services\Basket;
use Modules\Market\Services\Invites;
use Modules\Market\Services\OrderView;
use Modules\Market\Support\MarketRejected;

/** After the order: a problem with it, what the app has to tell, inviting friends, and orders that come every week. */
class CareController extends Controller
{
    public function problem(Request $request, string $uuid, ReportProblem $report, OrderView $view, ChannelOrders $orders): JsonResponse
    {
        $order = $this->order($request, $uuid);
        $data = $request->validate([
            'kind' => ['required', Rule::in(Problem::KINDS)],
            'note' => ['nullable', 'required_if:kind,other', 'string', 'max:500'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:6144'],
        ]);

        return $this->answer(function () use ($request, $order, $data, $report, $view, $orders) {
            $report($this->account($request), $order, $orders->find($order->uuid)?->number ?? '', $data['kind'], $data['note'] ?? null, $request->file('photo'));

            return ['order' => $view->one($order->unsetRelation('problem'))];
        }, 201);
    }

    public function notices(Request $request): JsonResponse
    {
        $account = $this->account($request);

        return response()->json(['notices' => $account->notices()->latest('id')->limit(50)->get()->map->toApp(), 'unread' => $account->notices()->whereNull('read_at')->count()]);
    }

    /** Up to the newest one the phone showed. */
    public function readNotices(Request $request): JsonResponse
    {
        $upTo = $request->validate(['up_to' => ['required', 'integer']])['up_to'];
        $this->account($request)->notices()->whereNull('read_at')->where('id', '<=', $upTo)->update(['read_at' => now()]);

        return $this->notices($request);
    }

    public function invite(Request $request, Invites $invites): JsonResponse
    {
        abort_unless($invites->on(), 409, __('This service is closed now.'));

        return response()->json($invites->toApp($this->account($request)));
    }

    public function repeats(Request $request): JsonResponse
    {
        return response()->json(['repeats' => $this->list($this->account($request))]);
    }

    /** What repeating an order costs each week, before the customer agrees. */
    public function repeatQuote(Request $request, string $uuid, SaveRepeat $save): JsonResponse
    {
        $data = $request->validate(['address_id' => ['nullable', 'integer']]);

        return $this->answer(function () use ($request, $uuid, $save, $data) {
            $made = $save->quote($this->account($request), $this->order($request, $uuid), $data['address_id'] ?? null);

            return ['quote' => $made['quote'], 'summary' => $made['summary']];
        });
    }

    public function storeRepeat(Request $request, string $uuid, SaveRepeat $save, AppServices $services): JsonResponse
    {
        abort_unless($services->on('repeat'), 409, __('This service is closed now.'));
        $data = $request->validate($this->when() + ['address_id' => ['nullable', 'integer'], 'total' => ['required', 'integer', 'min:0']]);

        return $this->answer(function () use ($request, $uuid, $save, $data) {
            $account = $this->account($request);
            $repeat = $save($account, $this->order($request, $uuid), $data);

            return ['id' => $repeat->id, 'repeats' => $this->list($account)];
        }, 201);
    }

    /** Other days, pause and go on, or agree to the price of today. */
    public function updateRepeat(Request $request, int $repeat, SaveRepeat $save, Basket $basket): JsonResponse
    {
        $account = $this->account($request);
        /** @var Repeat $row */
        $row = $account->repeats()->with(['store', 'address'])->findOrFail($repeat);
        $data = $request->validate(array_map(fn ($rules) => ['sometimes', ...$rules], $this->when()) + ['is_active' => ['sometimes', 'boolean'], 'total' => ['sometimes', 'integer', 'min:0']]);

        return $this->answer(function () use ($account, $row, $data, $save, $basket) {
            if (isset($data['total'])) {
                $quote = $basket->quote($row->store, $row->lines, $row->pickup, $row->address?->lat, $row->address?->lng);
                if ($quote['total'] !== (int) $data['total']) {
                    throw new MarketRejected('price_changed', __('The price changed: check the new total and confirm again.'), ['quote' => $quote], 409);
                }
                $data['problem'] = null;
            }
            $row->fill($data);
            $save->checkHours($row);
            $row->fill(['next_at' => $row->is_active ? $row->following() : null])->save();

            return ['repeats' => $this->list($account)];
        });
    }

    public function destroyRepeat(Request $request, int $repeat): JsonResponse
    {
        $account = $this->account($request);
        $account->repeats()->findOrFail($repeat)->delete();

        return response()->json(['repeats' => $this->list($account)]);
    }

    private function when(): array
    {
        return ['days' => ['required', 'array', 'min:1', 'max:7'], 'days.*' => ['integer', 'between:0,6'], 'time' => ['required', 'date_format:H:i']];
    }

    private function list(Account $account): mixed
    {
        return $account->repeats()->with(['store', 'address'])->orderBy('next_at')->orderBy('id')->get()->map->toApp();
    }

    private function account(Request $request): Account
    {
        return AuthenticateAccount::account($request);
    }

    private function order(Request $request, string $uuid): MarketOrder
    {
        return $this->account($request)->orders()->with('store')->where('uuid', $uuid)->firstOrFail();
    }

    private function answer(Closure $work, int $status = 200): JsonResponse
    {
        try {
            return response()->json($work(), $status);
        } catch (MarketRejected $e) {
            return response()->json(['reason' => $e->reason, 'message' => $e->getMessage()] + $e->details, $e->status);
        }
    }
}
