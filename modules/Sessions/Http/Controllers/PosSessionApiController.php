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

    public function close(Request $request, PosSession $session, CloseSession $close, SessionReport $report): JsonResponse
    {
        $data = $request->validate([
            'counted_cash' => ['required', 'regex:/^\d+(\.\d+)?$/'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
        $session = $close($session, $request->user(), Money::fromMajor($data['counted_cash']), $data['reason'] ?? null);

        return response()->json(['report' => $session->closing_summary]);
    }
}
