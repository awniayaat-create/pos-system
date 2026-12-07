<?php

namespace Modules\Accounting\Actions;

use App\Core\Money\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Models\BankStatementLine;
use Modules\Accounting\Models\JournalLine;

/** Bank statement lines in, then matched with the ledger's lines on that account (same amount, close dates). */
class ReconcileBank
{
    /**
     * Pasted or uploaded CSV: date, description, amount[, reference]. Amounts in major units, money out negative.
     *
     * @return int lines imported
     */
    public function import(int $accountId, string $csv): int
    {
        $rows = [];
        foreach (preg_split('/\r\n|\n|\r/', trim($csv)) as $n => $raw) {
            $cells = str_getcsv($raw);
            if (count($cells) < 3 || ! strtotime((string) $cells[0])) {
                if ($n === 0) {
                    continue; // a header row
                }
                throw ValidationException::withMessages(['csv' => __('Line :n is not "date, description, amount".', ['n' => $n + 1])]);
            }
            $amount = str_replace([',', ' '], '', (string) $cells[2]);
            if (! is_numeric($amount)) {
                throw ValidationException::withMessages(['csv' => __('Line :n is not "date, description, amount".', ['n' => $n + 1])]);
            }
            $rows[] = [
                'account_id' => $accountId, 'date' => date('Y-m-d', strtotime((string) $cells[0])), 'description' => mb_substr(trim((string) $cells[1]), 0, 200),
                'amount' => Money::fromMajor($amount), 'reference' => isset($cells[3]) ? mb_substr(trim((string) $cells[3]), 0, 64) : null,
                'created_at' => now(), 'updated_at' => now(),
            ];
        }
        DB::transaction(fn () => BankStatementLine::insert($rows));

        return count($rows);
    }

    /** Matches every open statement line with the one ledger line of the same amount within a few days. */
    public function autoMatch(int $accountId, int $days = 5): int
    {
        return DB::transaction(function () use ($accountId, $days) {
            $matched = 0;
            $taken = BankStatementLine::whereNotNull('journal_line_id')->pluck('journal_line_id')->all();
            foreach (BankStatementLine::where('account_id', $accountId)->whereNull('journal_line_id')->orderBy('date')->get() as $line) {
                $candidates = JournalLine::where('account_id', $accountId)->whereNotIn('id', $taken)
                    ->whereBetween('date', [$line->date->copy()->subDays($days)->toDateString(), $line->date->copy()->addDays($days)->toDateString()])
                    ->whereRaw('debit - credit = ?', [$line->amount])->get();
                if ($candidates->count() === 1) {
                    $line->update(['journal_line_id' => $candidates->first()->id]);
                    $taken[] = $candidates->first()->id;
                    $matched++;
                }
            }

            return $matched;
        });
    }

    public function match(BankStatementLine $line, ?int $journalLineId): void
    {
        if ($journalLineId !== null) {
            $j = JournalLine::findOrFail($journalLineId);
            if ($j->account_id !== $line->account_id || $j->debit - $j->credit !== $line->amount
                || BankStatementLine::where('journal_line_id', $j->id)->whereKeyNot($line->id)->exists()) {
                throw ValidationException::withMessages(['journal_line_id' => __('Pick a ledger line of the same account and amount that is not matched yet.')]);
            }
        }
        $line->update(['journal_line_id' => $journalLineId]);
    }
}
