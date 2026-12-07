<?php

namespace Modules\Accounting\Http\Controllers;

use App\Core\Audit\Audit;
use App\Core\Money\Money;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Accounting\Actions\ReverseEntry;
use Modules\Accounting\Contracts\Ledger;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Models\JournalEntry;
use Modules\Accounting\Models\JournalLine;

class JournalController extends Controller
{
    public function index(Request $request): Response
    {
        [$from, $to] = $this->period($request);
        $accountId = $request->integer('account') ?: null;
        $q = trim((string) $request->query('q', ''));

        $entries = JournalEntry::with(['lines.account', 'user:id,name'])->whereBetween('date', [$from, $to])
            ->when($accountId, fn ($w) => $w->whereHas('lines', fn ($l) => $l->where('account_id', $accountId)))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('number', $q)->orWhere('memo', 'like', "%{$q}%")))
            ->orderByDesc('date')->orderByDesc('id')->paginate(50)->withQueryString();

        $ledger = null;
        if ($accountId) {
            $account = Account::findOrFail($accountId);
            $sign = $account->debitNormal() ? 1 : -1;
            $opening = $sign * (int) JournalLine::where('account_id', $accountId)->where('date', '<', $from)->sum(DB::raw('debit - credit'));
            $running = $opening;
            $ledger = [
                'account' => $account->only(['id', 'code', 'name', 'type']),
                'opening' => $opening,
                'lines' => JournalLine::with('entry:id,number,memo')->where('account_id', $accountId)->whereBetween('date', [$from, $to])
                    ->orderBy('date')->orderBy('id')->limit(2000)->get()->map(function (JournalLine $l) use (&$running, $sign) {
                        $running += $sign * ($l->debit - $l->credit);

                        return ['id' => $l->id, 'date' => $l->date->toDateString(), 'number' => $l->entry->number, 'entry_id' => $l->journal_entry_id,
                            'memo' => $l->memo ?: $l->entry->memo, 'partner' => $l->partner, 'debit' => $l->debit, 'credit' => $l->credit, 'balance' => $running];
                    }),
            ];
            $ledger['closing'] = $running;
        }

        return Inertia::render('Accounting::Journal', [
            'entries' => $entries->through(fn (JournalEntry $e) => $e->toRow()),
            'ledger' => $ledger,
            'accounts' => Account::where('is_active', true)->orderBy('code')->get(['id', 'code', 'name', 'type']),
            'filters' => ['from' => $from, 'to' => $to, 'account' => $accountId, 'q' => $q],
        ]);
    }

    public function store(Request $request, Ledger $ledger): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date'],
            'memo' => ['required', 'string', 'max:200'],
            'lines' => ['required', 'array', 'min:2', 'max:50'],
            'lines.*.account_id' => ['required', 'integer', 'exists:accounts,id'],
            'lines.*.debit' => ['nullable', 'numeric', 'min:0'],
            'lines.*.credit' => ['nullable', 'numeric', 'min:0'],
            'lines.*.memo' => ['nullable', 'string', 'max:200'],
            'lines.*.partner' => ['nullable', 'string', 'max:120'],
        ]);
        $codes = Account::whereIn('id', array_column($data['lines'], 'account_id'))->pluck('code', 'id');
        $id = $ledger->post($data['date'], array_map(fn ($l) => [
            'account' => $codes[$l['account_id']],
            'debit' => Money::fromMajor((string) ($l['debit'] ?? '0')), 'credit' => Money::fromMajor((string) ($l['credit'] ?? '0')),
            'memo' => $l['memo'] ?? null, 'partner' => $l['partner'] ?? null,
        ], $data['lines']), $data['memo'], userId: $request->user()->id);
        Audit::log('journal.posted', JournalEntry::find($id), ['memo' => $data['memo']]);

        return back()->with('success', __('Entry posted.'));
    }

    public function reverse(Request $request, JournalEntry $entry, ReverseEntry $reverse): RedirectResponse
    {
        $reverse($entry->load('lines.account'), now(config('pos.timezone', 'UTC'))->toDateString(), $request->user()->id);

        return back()->with('success', __('Entry reversed.'));
    }

    private function period(Request $request): array
    {
        $tz = config('pos.timezone', 'UTC');

        return [
            $request->date('from')?->toDateString() ?? now($tz)->startOfMonth()->toDateString(),
            $request->date('to')?->toDateString() ?? now($tz)->toDateString(),
        ];
    }
}
