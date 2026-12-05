<?php

namespace Modules\BranchSync\Http\Controllers;

use App\Core\Audit\Audit;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\BranchSync\Models\OutboxEntry;
use Modules\BranchSync\Services\BranchSyncRunner;
use Modules\BranchSync\Support\HeadOfficeLink;

/** Branch: where head office is, and how the sync is going. */
class ConnectionController extends Controller
{
    public function show(BranchSyncRunner $runner): Response
    {
        $link = HeadOfficeLink::current();

        return Inertia::render('BranchSync::Connection', [
            'link' => ['url' => $link->url, 'has_token' => $link->token !== null, 'pull_prices' => $link->pullPrices],
            'state' => HeadOfficeLink::state(),
            'pending' => $runner->pending(),
            'failing' => OutboxEntry::whereNull('sent_at')->where('attempts', '>', 0)->orderBy('id')->limit(10)
                ->get()->map(fn (OutboxEntry $e) => ['number' => $e->payload['number'] ?? $e->order_id, 'attempts' => $e->attempts, 'error' => $e->error]),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'url' => ['nullable', 'url:http,https', 'max:255'],
            'token' => ['nullable', 'string', 'max:200', 'regex:/^[A-Za-z0-9_-]+\.[A-Za-z0-9]+$/'],
            'pull_prices' => ['boolean'],
        ]);
        $disconnect = empty($data['url']);
        HeadOfficeLink::save($data['url'] ?? null, $disconnect ? '' : ($data['token'] ?? null), (bool) ($data['pull_prices'] ?? true));
        if ($disconnect) {
            HeadOfficeLink::remember(['catalog_version' => 0, 'error' => null]);
        }
        Audit::log('branch_sync.link_changed', null, ['url' => $data['url'] ?? null, 'token_changed' => ! empty($data['token'])]);

        return back()->with('success', __('Saved.'));
    }

    public function run(BranchSyncRunner $runner): JsonResponse
    {
        return response()->json($runner->run());
    }
}
