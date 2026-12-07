<?php

namespace Modules\Accounting\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Contracts\Ledger;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Models\JournalEntry;

class EloquentLedger implements Ledger
{
    public function post(string $date, array $lines, ?string $memo = null, ?string $source = null, int|string|null $sourceId = null, ?int $userId = null): ?int
    {
        return DB::transaction(function () use ($date, $lines, $memo, $source, $sourceId, $userId) {
            if ($source !== null && JournalEntry::where('source', $source)->where('source_id', (string) $sourceId)->exists()) {
                return null;
            }
            $rows = [];
            foreach ($lines as $line) {
                $amount = (int) ($line['debit'] ?? 0) - (int) ($line['credit'] ?? 0);
                if ($amount === 0) {
                    continue;
                }
                $rows[] = [
                    'account_id' => $this->accountId($line['account']),
                    'debit' => max(0, $amount), 'credit' => max(0, -$amount),
                    'memo' => isset($line['memo']) ? mb_substr((string) $line['memo'], 0, 200) : null,
                    'partner' => isset($line['partner']) ? mb_substr((string) $line['partner'], 0, 120) : null,
                ];
            }
            $debit = array_sum(array_column($rows, 'debit'));
            if (! $rows || $debit !== array_sum(array_column($rows, 'credit'))) {
                throw ValidationException::withMessages(['lines' => __('Debits and credits must be equal.')]);
            }
            $entry = JournalEntry::create([
                'number' => $this->nextNumber(), 'date' => $date, 'source' => $source, 'source_id' => $sourceId === null ? null : (string) $sourceId,
                'memo' => $memo ? mb_substr($memo, 0, 200) : null, 'user_id' => $userId,
            ]);
            foreach ($rows as $row) {
                $entry->lines()->create($row + ['date' => $date]);
            }

            return $entry->id;
        });
    }

    public function accountForPaymentType(string $type, ?string $journalCode = null): string
    {
        if ($journalCode && Account::where('code', $journalCode)->exists()) {
            return $journalCode;
        }

        return match ($type) {
            'cash' => 'cash',
            'foreign_cash' => 'cash_foreign',
            'credit' => 'receivable',
            'voucher' => 'stored_value',
            'points' => 'loyalty',
            'bank' => 'bank',
            default => 'clearing', // card terminals and wallets settle to the bank later
        };
    }

    private function accountId(string $keyOrCode): int
    {
        return (int) (Account::where('key', $keyOrCode)->value('id') ?? Account::where('code', $keyOrCode)->value('id')
            ?? throw ValidationException::withMessages(['lines' => __('Unknown account: :code', ['code' => $keyOrCode])]));
    }

    private function nextNumber(): string
    {
        $last = (int) JournalEntry::lockForUpdate()->max('id');

        return 'JV-'.str_pad((string) ($last + 1), 6, '0', STR_PAD_LEFT);
    }
}
