<?php

namespace Modules\Accounting\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Models\Account;

/**
 * Trial balance, income statement and balance sheet from the journal. A balance is shown in the account's
 * normal direction (assets and expenses: debit − credit; the rest: credit − debit); groups add up their children.
 */
class Statements
{
    /** @return Collection<int, array{id: int, code: string, name: string, type: string, parent_id: ?int, depth: int, debit: int, credit: int, balance: int, is_group: bool}> */
    public function balances(?string $from, string $to): Collection
    {
        $sums = DB::table('journal_lines')->when($from, fn ($q) => $q->where('date', '>=', $from))->where('date', '<=', $to)
            ->groupBy('account_id')->selectRaw('account_id, SUM(debit) d, SUM(credit) c')->get()->keyBy('account_id');
        $accounts = Account::orderBy('code')->get();
        $children = $accounts->groupBy('parent_id');

        $rows = [];
        $walk = function (?int $parentId, int $depth) use (&$walk, &$rows, $children, $sums) {
            foreach ($children[$parentId] ?? [] as $a) {
                $index = count($rows);
                $rows[] = null;
                [$d, $c] = [(int) ($sums[$a->id]->d ?? 0), (int) ($sums[$a->id]->c ?? 0)];
                $own = $a->debitNormal() ? $d - $c : $c - $d; // posted to this account itself
                foreach ($walk($a->id, $depth + 1) as [$cd, $cc]) {
                    $d += $cd;
                    $c += $cc;
                }
                $rows[$index] = [
                    'id' => $a->id, 'code' => $a->code, 'name' => $a->name, 'type' => $a->type, 'parent_id' => $a->parent_id, 'key' => $a->key,
                    'is_active' => $a->is_active, 'depth' => $depth, 'debit' => $d, 'credit' => $c,
                    'balance' => $a->debitNormal() ? $d - $c : $c - $d, 'own' => $own, 'is_group' => isset($children[$a->id]),
                ];
                $out[] = [$d, $c];
            }

            return $out ?? [];
        };
        $walk(null, 0);

        return collect($rows);
    }

    /** @return array{income: list<array>, expense: list<array>, total_income: int, total_expense: int, net: int} */
    public function profitAndLoss(string $from, string $to): array
    {
        $rows = $this->balances($from, $to);
        $income = $rows->where('type', 'income')->values();
        $expense = $rows->where('type', 'expense')->values();
        $ti = (int) $income->sum('own');
        $te = (int) $expense->sum('own');

        return ['income' => $income->all(), 'expense' => $expense->all(), 'total_income' => $ti, 'total_expense' => $te, 'net' => $ti - $te];
    }

    /** Assets = liabilities + equity, with this period's result (income − expenses, never closed) on the equity side. */
    public function balanceSheet(string $at): array
    {
        $rows = $this->balances(null, $at);
        // By each account's own postings, so a group holding another type (2 holds equity) is not counted twice.
        $top = fn (string $type) => (int) $rows->where('type', $type)->sum('own');
        $result = $top('income') - $top('expense');
        $assets = $top('asset');
        $liabilities = $top('liability');
        $equity = $top('equity');

        return [
            'assets' => $rows->where('type', 'asset')->values()->all(),
            'liabilities' => $rows->whereIn('type', ['liability', 'equity'])->values()->all(),
            'total_assets' => $assets, 'total_liabilities' => $liabilities, 'total_equity' => $equity, 'result' => $result,
            'balanced' => $assets === $liabilities + $equity + $result,
        ];
    }
}
