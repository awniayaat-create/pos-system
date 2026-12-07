<?php

namespace Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Accounting\Actions\ReconcileBank;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Models\BankStatementLine;
use Modules\Accounting\Models\JournalLine;

class BankController extends Controller
{
    public function index(Request $request): Response
    {
        $banks = Account::where('type', 'asset')->where(fn ($q) => $q->whereIn('key', ['bank', 'clearing'])->orWhere('code', 'like', '183%'))->orderBy('code')->get(['id', 'code', 'name']);
        $accountId = $request->integer('account') ?: $banks->first()?->id;
        $lines = BankStatementLine::with('journalLine.entry:id,number,memo')->where('account_id', $accountId)->orderByDesc('date')->orderByDesc('id')->limit(500)->get();
        $taken = BankStatementLine::whereNotNull('journal_line_id')->pluck('journal_line_id')->all();
        $open = JournalLine::with('entry:id,number,memo')->where('account_id', $accountId)->whereNotIn('id', $taken)->orderByDesc('date')->limit(300)->get();

        $book = (int) JournalLine::where('account_id', $accountId)->sum(DB::raw('debit - credit'));
        $statement = (int) BankStatementLine::where('account_id', $accountId)->sum('amount');

        return Inertia::render('Accounting::Bank', [
            'banks' => $banks,
            'accountId' => $accountId,
            'lines' => $lines->map(fn (BankStatementLine $l) => [
                'id' => $l->id, 'date' => $l->date->toDateString(), 'description' => $l->description, 'reference' => $l->reference, 'amount' => $l->amount,
                'match' => $l->journalLine ? ['id' => $l->journalLine->id, 'number' => $l->journalLine->entry->number, 'memo' => $l->journalLine->memo ?: $l->journalLine->entry->memo] : null,
            ]),
            'open' => $open->map(fn (JournalLine $j) => ['id' => $j->id, 'date' => $j->date->toDateString(), 'number' => $j->entry->number, 'memo' => $j->memo ?: $j->entry->memo, 'amount' => $j->debit - $j->credit]),
            'totals' => ['book' => $book, 'statement' => $statement, 'unmatched' => $lines->whereNull('journal_line_id')->count()],
        ]);
    }

    public function import(Request $request, ReconcileBank $bank): RedirectResponse
    {
        $data = $request->validate(['account_id' => ['required', 'integer', 'exists:accounts,id'], 'csv' => ['required', 'string', 'max:200000']]);
        $n = $bank->import((int) $data['account_id'], $data['csv']);
        $m = $bank->autoMatch((int) $data['account_id']);

        return back()->with('success', __(':n lines imported, :m matched.', ['n' => $n, 'm' => $m]));
    }

    public function auto(Request $request, ReconcileBank $bank): RedirectResponse
    {
        $m = $bank->autoMatch((int) $request->validate(['account_id' => ['required', 'integer', 'exists:accounts,id']])['account_id']);

        return back()->with('success', __(':n lines matched.', ['n' => $m]));
    }

    public function match(Request $request, BankStatementLine $line, ReconcileBank $bank): RedirectResponse
    {
        $bank->match($line, $request->validate(['journal_line_id' => ['nullable', 'integer']])['journal_line_id'] ?? null);

        return back()->with('success', __('Saved.'));
    }

    public function destroy(BankStatementLine $line): RedirectResponse
    {
        $line->delete();

        return back()->with('success', __('Deleted.'));
    }
}
