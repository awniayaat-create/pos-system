<?php

namespace App\Http\Controllers;

use App\Core\Audit\Audit;
use App\Core\Permissions\Approvals;
use App\Core\Permissions\PermissionRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PinController extends Controller
{
    /** Manager approval: PIN + permission → signed approval token. */
    public function approve(Request $request, Approvals $approvals, PermissionRegistry $permissions): JsonResponse
    {
        $data = $request->validate(['pin' => ['required', 'string', 'max:12'], 'permission' => ['required', 'string']]);
        abort_unless($permissions->has($data['permission']), 422);

        $approver = $approvals->approverByPin($data['pin'], $data['permission']);
        Audit::log('approval.granted', null, ['permission' => $data['permission']], $request->user()->id, $approver->id);

        return response()->json([
            'token' => $approvals->issueToken($approver, $data['permission']),
            'approver' => $approver->only(['id', 'name']),
        ]);
    }

    /** Switch the cashier on a shared screen: PIN → the user, if they may sell. */
    public function cashier(Request $request, Approvals $approvals): JsonResponse
    {
        $data = $request->validate(['pin' => ['required', 'string', 'max:12']]);
        $cashier = $approvals->approverByPin($data['pin'], 'pos.sell');

        return response()->json([
            'token' => $approvals->issueToken($cashier, 'pos.sell'),
            'cashier' => $cashier->only(['id', 'name', 'role']),
        ]);
    }
}
