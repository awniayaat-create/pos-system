<?php

namespace Modules\Accounting\Actions;

use App\Core\Audit\Audit;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Contracts\Ledger;
use Modules\Accounting\Models\JournalEntry;

/** Entries are never edited or deleted: a mistake is undone by the opposite entry. */
class ReverseEntry
{
    public function __construct(private Ledger $ledger) {}

    public function __invoke(JournalEntry $entry, string $date, int $userId): int
    {
        if ($entry->reversal_of || JournalEntry::where('reversal_of', $entry->id)->exists()) {
            throw ValidationException::withMessages(['entry' => __('This entry is already reversed.')]);
        }
        $id = $this->ledger->post($date, $entry->lines->map(fn ($l) => [
            'account' => $l->account->code, 'debit' => $l->credit, 'credit' => $l->debit, 'memo' => $l->memo, 'partner' => $l->partner,
        ])->all(), __('Reversal of :number', ['number' => $entry->number]), 'reversal', $entry->id, $userId);
        JournalEntry::whereKey($id)->update(['reversal_of' => $entry->id]);
        Audit::log('journal.reversed', $entry, ['reversal' => $id], $userId);

        return $id;
    }
}
