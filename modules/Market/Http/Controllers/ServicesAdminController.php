<?php

namespace Modules\Market\Http\Controllers;

use App\Core\Audit\Audit;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Channels\Contracts\ChannelOrders;
use Modules\Market\Actions\AcceptApplication;
use Modules\Market\Actions\AnswerProblem;
use Modules\Market\Models\Application;
use Modules\Market\Models\MarketOrder;
use Modules\Market\Models\Point;
use Modules\Market\Models\Prize;
use Modules\Market\Models\Problem;
use Modules\Market\Models\Spin;
use Modules\Market\Models\Worker;
use Modules\Market\Services\AccessCodes;
use Modules\Market\Services\AppServices;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Back office of the app's services: who wants to join, who looks for work, and the wheel's prizes. */
class ServicesAdminController extends Controller
{
    public function index(AppServices $services, ChannelOrders $orders): Response
    {
        return Inertia::render('Market::Services', [
            'applications' => Application::orderByRaw("case state when 'new' then 0 when 'contacted' then 1 else 2 end")->latest('id')->limit(200)->get()
                ->map(fn (Application $a) => $a->only(['id', 'kind', 'name', 'phone', 'city', 'age', 'vehicle', 'experienced', 'business', 'business_kind', 'note', 'state', 'store_id', 'user_id']) + ['date' => $this->date($a->created_at)]),
            'workers' => Worker::withCount('reports')->orderByRaw("case state when 'pending' then 0 else 1 end")->orderByDesc('reports_count')->latest('id')->limit(300)->get()
                ->map(fn (Worker $w) => $w->toOwner() + ['reports' => $w->reports_count, 'date' => $this->date($w->updated_at)]),
            'prizes' => Prize::orderBy('sort')->orderBy('id')->get()->map->only(['id', 'label', 'kind', 'fee', 'min_order', 'points', 'weight', 'is_active', 'sort']),
            'problems' => $this->problems($orders),
            'commission' => (float) Setting::get('market.commission', 0),
            'shown' => $services->shown(),
            'stats' => [
                'spins' => Spin::where('day', now((string) config('pos.timezone'))->toDateString())->count(),
                'points' => (int) Point::sum('points'),
            ],
        ]);
    }

    public function application(Request $request, Application $application): RedirectResponse
    {
        abort_if($application->state === 'accepted' && $application->user_id, 422, __('This request is accepted already.'));
        $application->update($request->validate(['state' => ['required', Rule::in(['new', 'contacted', 'rejected'])]]));
        Audit::log('market_application.'.$application->state, $application, ['name' => $application->name, 'kind' => $application->kind]);

        return back()->with('success', __('Application updated.'));
    }

    /** The account and the store (or the driver) at once. The code goes back in this answer only. */
    public function accept(Request $request, Application $application, AcceptApplication $accept, AccessCodes $access): JsonResponse
    {
        $data = $request->validate(['commission' => ['nullable', 'numeric', 'between:0,90']]);
        $user = $accept($application, (float) ($data['commission'] ?? 0));

        return response()->json(['access' => $access->handOver($user)])->header('Cache-Control', 'no-store');
    }

    public function worker(Request $request, Worker $worker): RedirectResponse
    {
        $worker->update($request->validate(['state' => ['required', Rule::in(['approved', 'rejected'])]]));
        if ($worker->state === 'approved') {
            $worker->reports()->delete(); // looked at
        }
        Audit::log('market_worker.'.$worker->state, $worker, ['name' => $worker->name]);

        return back()->with('success', __('Profile updated.'));
    }

    public function destroyWorker(Worker $worker): RedirectResponse
    {
        Audit::log('market_worker.deleted', $worker, ['name' => $worker->name]);
        $worker->delete();

        return back()->with('success', __('Profile deleted.'));
    }

    public function savePrize(Request $request, ?Prize $prize = null): RedirectResponse
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:40'],
            'kind' => ['required', Rule::in(Prize::KINDS)],
            'fee' => ['required', 'integer', 'min:0'],
            'min_order' => ['required', 'integer', 'min:0'],
            'points' => ['required', 'integer', 'between:0,100000', Rule::when($request->input('kind') === 'points', ['min:1'])],
            'weight' => ['required', 'integer', 'between:0,1000'],
            'sort' => ['required', 'integer', 'min:0'],
            'is_active' => ['boolean'],
        ]);
        $prize = Prize::updateOrCreate(['id' => $prize?->id], $data);
        Audit::log('market_prize.saved', $prize, $data);

        return back()->with('success', __('Prize saved.'));
    }

    public function destroyPrize(Prize $prize): RedirectResponse
    {
        Audit::log('market_prize.deleted', $prize, ['label' => $prize->label]);
        $prize->delete();

        return back()->with('success', __('Prize deleted.'));
    }

    public function answerProblem(Request $request, Problem $problem, AnswerProblem $answer): RedirectResponse
    {
        $data = $request->validate(['state' => ['required', Rule::in(['seen', 'solved'])], 'answer' => ['nullable', 'required_if:state,solved', 'string', 'max:300'], 'amount' => ['nullable', 'integer', 'min:0', 'max:1000000']]);
        if ($data['state'] === 'seen') {
            $problem->update(['state' => 'seen']);

            return back();
        }
        $answer($problem, $data['answer'], (int) ($data['amount'] ?? 0));

        return back()->with('success', __('The answer was sent to the customer.'));
    }

    public function problemPhoto(Problem $problem): StreamedResponse
    {
        abort_unless($problem->photo_path && Storage::disk('local')->exists($problem->photo_path), 404);

        return Storage::disk('local')->response($problem->photo_path, null, ['Cache-Control' => 'private, max-age=300', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** @return list<array> the ones waiting first, each with its order */
    private function problems(ChannelOrders $orders): array
    {
        $rows = Problem::with(['account', 'coupon'])->orderByRaw("case state when 'new' then 0 when 'seen' then 1 else 2 end")->latest('id')->limit(200)->get();
        $data = $orders->findMany($rows->pluck('order_uuid')->all());
        $own = MarketOrder::with('store:id,name,phone')->whereIn('uuid', $rows->pluck('order_uuid'))->get()->keyBy('uuid');

        return $rows->map(function (Problem $p) use ($data, $own) {
            $order = $data[$p->order_uuid] ?? null;
            $store = $own->get($p->order_uuid)?->store;

            return $p->only(['id', 'kind', 'note', 'state', 'answer']) + [
                'photo' => $p->photo_path ? route('admin.market.problems.photo', $p) : null, 'amount' => $p->coupon?->amount, 'date' => $this->date($p->created_at),
                'name' => $order?->customerName ?? $p->account?->name, 'phone' => $order?->customerPhone ?? $p->account?->localPhone(), 'courier' => $order?->courier,
                'number' => $order?->number, 'total' => $order?->total, 'store' => $store?->name, 'store_phone' => $store?->phone,
                'lines' => $order ? array_values(array_map(fn ($l) => (float) $l['quantity'].' × '.$l['name'], array_filter($order->lines, fn ($l) => empty($l['fee'])))) : [],
            ];
        })->all();
    }

    private function date(mixed $at): ?string
    {
        return $at?->timezone((string) config('pos.timezone'))->format('Y-m-d H:i');
    }
}
