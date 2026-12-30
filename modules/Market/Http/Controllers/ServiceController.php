<?php

namespace Modules\Market\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Market\Actions\RedeemPoints;
use Modules\Market\Actions\SpinWheel;
use Modules\Market\Http\Middleware\AuthenticateAccount;
use Modules\Market\Models\Account;
use Modules\Market\Models\Application;
use Modules\Market\Models\Point;
use Modules\Market\Models\Prize;
use Modules\Market\Models\Store;
use Modules\Market\Models\Worker;
use Modules\Market\Models\WorkerReport;
use Modules\Market\Services\AppServices;
use Modules\Market\Support\MarketRejected;

/** The app's services: the wheel of luck, points, people looking for work, and joining as a driver or a shop. */
class ServiceController extends Controller
{
    public function __construct(private AppServices $services) {}

    public function wheel(Request $request): JsonResponse
    {
        $account = AuthenticateAccount::account($request);

        return response()->json([
            'prizes' => $this->services->prizes()->map(fn (Prize $p) => $p->only(['id', 'label', 'kind']))->values(),
            'today' => $account ? SpinWheel::today($account)?->toApp() : null,
            'next_at' => now((string) config('pos.timezone'))->addDay()->startOfDay()->toIso8601String(),
            'code_days' => $this->services->codeDays(),
        ]);
    }

    public function spin(Request $request, SpinWheel $spin): JsonResponse
    {
        $account = AuthenticateAccount::account($request);
        try {
            return response()->json(['spin' => $spin($account)->load('coupon')->toApp(), 'codes' => $account->codes()]);
        } catch (MarketRejected $e) {
            return $this->rejected($e);
        }
    }

    public function points(Request $request): JsonResponse
    {
        return response()->json($this->pointsOf(AuthenticateAccount::account($request)));
    }

    public function redeem(Request $request, RedeemPoints $redeem): JsonResponse
    {
        $account = AuthenticateAccount::account($request);
        try {
            $coupon = $redeem($account);
        } catch (MarketRejected $e) {
            return $this->rejected($e);
        }

        return response()->json(['code' => $coupon->toApp()] + $this->pointsOf($account), 201);
    }

    /** Approved people only. Filtered here, so the list stays light. */
    public function workers(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:60'], 'trade' => ['nullable', Rule::in(array_keys(Worker::TRADES))], 'page' => ['nullable', 'integer', 'min:1']]);
        $on = $this->services->on('jobs');
        $page = Worker::where('state', 'approved')->when(! $on, fn ($query) => $query->whereRaw('0 = 1'))
            ->when($data['trade'] ?? null, fn ($query, $trade) => $query->where('trade', $trade))
            ->when($data['q'] ?? null, function ($query, $q) {
                $like = '%'.addcslashes($q, '%_\\').'%';
                $trades = array_column(array_filter(Worker::trades(), fn ($t) => mb_stripos($t['label'], $q) !== false), 'key');
                $query->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('city', 'like', $like)->orWhere('about', 'like', $like)->orWhereIn('trade', $trades));
            })
            ->latest('updated_at')->latest('id')->simplePaginate(30);

        return response()->json([
            'workers' => collect($page->items())->map->toApp(),
            'more' => $page->hasMorePages(),
            'trades' => Worker::trades(),
            // Only trades someone offers make a filter.
            'offered' => $on ? Worker::where('state', 'approved')->distinct()->pluck('trade') : [],
        ]);
    }

    public function contact(Worker $worker): JsonResponse
    {
        abort_unless($worker->state === 'approved' && $this->services->on('jobs'), 404);
        abort_unless(filled($worker->phone), 409, __('This is a sample profile: it has no phone number.'));

        return response()->json(['phone' => $worker->phone]);
    }

    public function report(Request $request, Worker $worker): JsonResponse
    {
        abort_unless($worker->state === 'approved', 404);
        WorkerReport::insertOrIgnore(['worker_id' => $worker->id, 'account_id' => AuthenticateAccount::account($request)->id, 'created_at' => now(), 'updated_at' => now()]);

        return response()->json(['ok' => true]);
    }

    public function profile(Request $request): JsonResponse
    {
        return response()->json(['worker' => $this->own($request)?->toOwner(), 'trades' => Worker::trades()]);
    }

    /** Every change is looked at again before others see it. */
    public function saveProfile(Request $request): JsonResponse
    {
        abort_unless($this->services->on('jobs'), 409, __('This service is closed now.'));
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'phone' => ['required', 'string', 'regex:/^[0-9+ ]{7,20}$/'],
            'trade' => ['required', Rule::in(array_keys(Worker::TRADES))],
            'city' => ['required', 'string', 'max:60'],
            'age' => ['required', 'integer', 'between:18,80'],
            'experience' => ['required', 'integer', 'between:0,60', 'lt:age'],
            'about' => ['nullable', 'string', 'max:500'],
        ]);
        $worker = Worker::updateOrCreate(['account_id' => AuthenticateAccount::account($request)->id], $data + ['about' => null, 'state' => 'pending']);

        return response()->json(['worker' => $worker->toOwner()]);
    }

    public function destroyProfile(Request $request): JsonResponse
    {
        $this->own($request)?->delete();

        return response()->json(['worker' => null]);
    }

    public function applications(Request $request): JsonResponse
    {
        return response()->json(['applications' => Application::where('account_id', AuthenticateAccount::account($request)->id)->latest('id')->limit(10)->get()->map->toApp()]);
    }

    public function apply(Request $request): JsonResponse
    {
        abort_unless($this->services->on('join'), 409, __('This service is closed now.'));
        $account = AuthenticateAccount::account($request);
        $data = $request->validate([
            'kind' => ['required', Rule::in(['driver', 'store'])],
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'phone' => ['required', 'string', 'regex:/^[0-9+ ]{7,20}$/'],
            'city' => ['required', 'string', 'max:60'],
            'age' => ['nullable', 'required_if:kind,driver', 'integer', 'between:18,70'],
            'vehicle' => ['nullable', 'required_if:kind,driver', Rule::in(Application::VEHICLES)],
            'experienced' => ['boolean'],
            'business' => ['nullable', 'required_if:kind,store', 'string', 'max:80'],
            'business_kind' => ['nullable', 'required_if:kind,store', Rule::in(Store::KINDS)],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $open = Application::where('account_id', $account->id)->where('kind', $data['kind'])->whereIn('state', ['new', 'contacted'])->first();
        // Sent again while it waits: the last words count.
        $application = $open ?? new Application(['account_id' => $account->id]);
        $application->fill($data)->save();

        return response()->json(['application' => $application->refresh()->toApp()], $open ? 200 : 201);
    }

    private function own(Request $request): ?Worker
    {
        return Worker::where('account_id', AuthenticateAccount::account($request)->id)->first();
    }

    private function pointsOf(?Account $account): array
    {
        return [
            'balance' => $account?->balance() ?? 0, 'per_order' => $this->services->perOrder(), 'goal' => $this->services->goal(), 'code_days' => $this->services->codeDays(),
            'codes' => $account?->codes() ?? [],
            'history' => $account ? $account->points()->latest('id')->limit(30)->get()->map(fn (Point $p) => ['points' => $p->points, 'reason' => $p->reason, 'at' => $p->created_at->toIso8601String()]) : [],
        ];
    }

    private function rejected(MarketRejected $e): JsonResponse
    {
        return response()->json(['reason' => $e->reason, 'message' => $e->getMessage()], $e->status);
    }
}
