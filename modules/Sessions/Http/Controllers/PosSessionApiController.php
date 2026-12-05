<?php

namespace Modules\Sessions\Http\Controllers;

use App\Core\Money\Money;
use App\Core\Permissions\Approvals;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Sessions\Actions\CloseSession;
use Modules\Sessions\Actions\OpenSession;
use Modules\Sessions\Actions\RecordCashMove;
use Modules\Sessions\Actions\RecordHeartbeat;
use Modules\Sessions\Models\PosConfig;
use Modules\Sessions\Models\PosSession;
use Modules\Sessions\Services\SessionReport;

/** JSON endpoints used by the cashier screen. */
class PosSessionApiController extends Controller
{
    public function open(Request $request, PosConfig $posConfig, OpenSession $open): JsonResponse
    {
        $data = $request->validate(['opening_cash' => ['required', 'regex:/^\d+(\.\d+)?$/']]);
        $session = $open($posConfig, $request->user(), Money::fromMajor($data['opening_cash']));

        return response()->json(['session' => $session->toData()->toArray()], 201);
    }

    public function report(PosSession $session, SessionReport $report): JsonResponse
    {
        return response()->json($report->build($session->load(['config', 'opener', 'closer'])));
    }

    public function cashMove(Request $request, PosSession $session, RecordCashMove $record, Approvals $approvals): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', 'in:in,out'],
            'amount' => ['required', 'regex:/^\d+(\.\d+)?$/'],
            'reason' => ['required', 'string', 'max:255'],
            'approval' => ['nullable', 'string'],
        ]);
        $approver = $request->user()->hasPermission('pos.cash_move') ? null : $approvals->approverFromToken($data['approval'] ?? null, 'pos.cash_move');
        abort_unless($request->user()->hasPermission('pos.cash_move') || $approver, 403, __('A manager must approve this.'));

        $move = $record($session, $request->user(), $data['type'], Money::fromMajor($data['amount']), $data['reason'], $approver);

        return response()->json(['move' => $move], 201);
    }

    /** A device reports in (every minute while the cashier screen is open). */
    public function heartbeat(Request $request, RecordHeartbeat $record): JsonResponse
    {
        $data = $request->validate([
            'device_id' => ['required', 'uuid'],
            'name' => ['nullable', 'string', 'max:100'],
            'config_id' => ['nullable', 'integer', 'exists:pos_configs,id'],
            'session_id' => ['nullable', 'integer', 'exists:pos_sessions,id'],
            'pending' => ['integer', 'min:0'],
            'rejected' => ['integer', 'min:0'],
            'app_version' => ['nullable', 'string', 'max:40'],
        ]);
        $device = $record($request->user(), $data, $request->userAgent());
        $session = $device->pos_session_id ? PosSession::find($device->pos_session_id) : null;

        return response()->json(['ok' => true, 'server_time' => now()->toIso8601String(), 'session_state' => $session?->state]);
    }

    public function close(Request $request, PosSession $session, CloseSession $close, SessionReport $report): JsonResponse
    {
        $data = $request->validate([
            'counted_cash' => ['required', 'regex:/^\d+(\.\d+)?$/'],
            'reason' => ['nullable', 'string', 'max:500'],
            'device_id' => ['nullable', 'uuid'],
            'force' => ['boolean'],
        ]);
        $session = $close($session, $request->user(), Money::fromMajor($data['counted_cash']), $data['reason'] ?? null, $data['device_id'] ?? null, (bool) ($data['force'] ?? false));

        return response()->json(['report' => $session->closing_summary]);
    }
}
