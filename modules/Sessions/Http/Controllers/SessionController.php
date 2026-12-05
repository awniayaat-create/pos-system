<?php

namespace Modules\Sessions\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Sessions\Models\PosConfig;
use Modules\Sessions\Models\PosSession;
use Modules\Sessions\Services\SessionReport;

class SessionController extends Controller
{
    public function index(Request $request): Response
    {
        $sessions = PosSession::with(['config:id,name,code', 'opener:id,name', 'closer:id,name'])
            ->when($request->integer('config'), fn ($q, $c) => $q->where('pos_config_id', $c))
            ->when($request->string('state')->toString(), fn ($q, $s) => $q->where('state', $s))
            ->latest('id')
            ->paginate(30)
            ->withQueryString()
            ->through(fn (PosSession $s) => [
                'id' => $s->id,
                'name' => $s->name(),
                'register' => $s->config->name,
                'state' => $s->state,
                'opened_by' => $s->opener?->name,
                'opened_at' => $s->opened_at->toIso8601String(),
                'closed_at' => $s->closed_at?->toIso8601String(),
                'total' => $s->closing_summary['sales']['total'] ?? null,
                'difference' => $s->difference,
            ]);

        return Inertia::render('Sessions::Sessions/Index', [
            'sessions' => $sessions,
            'configs' => PosConfig::orderBy('code')->get(['id', 'name']),
            'filters' => $request->only(['config', 'state']),
        ]);
    }

    public function show(PosSession $session, SessionReport $report): Response
    {
        $session->load(['config', 'opener', 'closer']);

        return Inertia::render('Sessions::Sessions/Show', [
            // A closed session shows the Z report as it was printed.
            'report' => $session->isOpen() ? $report->build($session) : ($session->closing_summary ?? $report->build($session)),
        ]);
    }
}
