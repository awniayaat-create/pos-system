<?php

namespace Modules\SelfOrder\Http\Controllers;

use App\Core\Audit\Audit;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\SelfOrder\Models\OrderPoint;

/** Tables' QR codes and kiosks: add them, print the QR codes, cut off an old print. */
class PointController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('SelfOrder::Points/Index', [
            'points' => OrderPoint::orderBy('kind')->orderBy('id')->get()->map(fn (OrderPoint $p) => ['id' => $p->id, 'name' => $p->name, 'kind' => $p->kind, 'is_active' => $p->is_active, 'url' => $p->url()]),
            'enabled' => (bool) Setting::get('self_order.enabled', true),
        ]);
    }

    public function print(Request $request): Response
    {
        $ids = array_map('intval', (array) $request->query('ids', []));

        return Inertia::render('SelfOrder::Points/Print', [
            'points' => OrderPoint::where('is_active', true)->when($ids, fn ($q) => $q->whereIn('id', $ids))->orderBy('id')->get()
                ->map(fn (OrderPoint $p) => ['id' => $p->id, 'name' => $p->name, 'kind' => $p->kind, 'url' => $p->url()]),
            'company' => Setting::get('company.name') ?: config('app.name'),
        ]);
    }

    /** One point, or "Table 1" to "Table N" at once. */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:50'],
            'kind' => ['required', Rule::in(['table', 'kiosk', 'counter'])],
            'count' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);
        $count = (int) ($data['count'] ?? 1);
        for ($i = 1; $i <= $count; $i++) {
            $point = OrderPoint::create(['name' => $count > 1 ? "{$data['name']} {$i}" : $data['name'], 'kind' => $data['kind'], 'token' => OrderPoint::newToken()]);
        }
        Audit::log('self_order.points_added', $point, ['name' => $data['name'], 'count' => $count]);

        return back()->with('success', __('Saved.'));
    }

    public function update(Request $request, OrderPoint $point): RedirectResponse
    {
        $point->update($request->validate([
            'name' => ['required', 'string', 'max:60'],
            'is_active' => ['boolean'],
        ]));

        return back()->with('success', __('Saved.'));
    }

    /** A new link: QR codes printed before stop working (a photo of the QR went around). */
    public function token(OrderPoint $point): RedirectResponse
    {
        $point->update(['token' => OrderPoint::newToken()]);
        Audit::log('self_order.token_changed', $point);

        return back()->with('success', __('New QR code made. Print it again.'));
    }

    public function destroy(OrderPoint $point): RedirectResponse
    {
        Audit::log('self_order.point_deleted', $point, ['name' => $point->name]);
        $point->delete();

        return back()->with('success', __('Deleted.'));
    }
}
