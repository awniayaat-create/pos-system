<?php

namespace Modules\Market\Http\Controllers;

use App\Core\Audit\Audit;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Market\Models\Application;
use Modules\Market\Models\Point;
use Modules\Market\Models\Prize;
use Modules\Market\Models\Spin;
use Modules\Market\Models\Worker;
use Modules\Market\Services\AppServices;

/** Back office of the app's services: who wants to join, who looks for work, and the wheel's prizes. */
class ServicesAdminController extends Controller
{
    public function index(AppServices $services): Response
    {
        return Inertia::render('Market::Services', [
            'applications' => Application::orderByRaw("case state when 'new' then 0 when 'contacted' then 1 else 2 end")->latest('id')->limit(200)->get()
                ->map(fn (Application $a) => $a->only(['id', 'kind', 'name', 'phone', 'city', 'age', 'vehicle', 'experienced', 'business', 'business_kind', 'note', 'state']) + ['date' => $this->date($a->created_at)]),
            'workers' => Worker::withCount('reports')->orderByRaw("case state when 'pending' then 0 else 1 end")->orderByDesc('reports_count')->latest('id')->limit(300)->get()
                ->map(fn (Worker $w) => $w->toOwner() + ['reports' => $w->reports_count, 'date' => $this->date($w->updated_at)]),
            'prizes' => Prize::orderBy('sort')->orderBy('id')->get()->map->only(['id', 'label', 'kind', 'fee', 'min_order', 'points', 'weight', 'is_active', 'sort']),
            'shown' => $services->shown(),
            'stats' => [
                'spins' => Spin::where('day', now((string) config('pos.timezone'))->toDateString())->count(),
                'points' => (int) Point::sum('points'),
            ],
        ]);
    }

    public function application(Request $request, Application $application): RedirectResponse
    {
        $application->update($request->validate(['state' => ['required', Rule::in(Application::STATES)]]));
        Audit::log('market_application.'.$application->state, $application, ['name' => $application->name, 'kind' => $application->kind]);

        return back()->with('success', __('Application updated.'));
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

    private function date(mixed $at): ?string
    {
        return $at?->timezone((string) config('pos.timezone'))->format('Y-m-d H:i');
    }
}
