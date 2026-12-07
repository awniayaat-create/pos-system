<?php

namespace Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Accounting\Services\Statements;

class StatementController extends Controller
{
    public function show(Request $request, Statements $statements): Response
    {
        $tz = config('pos.timezone', 'UTC');
        $from = $request->date('from')?->toDateString() ?? now($tz)->startOfYear()->toDateString();
        $to = $request->date('to')?->toDateString() ?? now($tz)->toDateString();
        $trial = $statements->balances($from, $to)->filter(fn ($r) => ! $r['is_group'] && ($r['debit'] || $r['credit']))->values();

        return Inertia::render('Accounting::Statements', [
            'filters' => ['from' => $from, 'to' => $to],
            'pnl' => $statements->profitAndLoss($from, $to),
            'balance' => $statements->balanceSheet($to),
            'trial' => ['rows' => $trial, 'debit' => (int) $trial->sum('debit'), 'credit' => (int) $trial->sum('credit')],
        ]);
    }
}
