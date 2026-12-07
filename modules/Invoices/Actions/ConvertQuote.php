<?php

namespace Modules\Invoices\Actions;

use App\Core\Audit\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Invoices\Models\SalesDocument;

/** Quotation workflow: send (it gets its number), accept or decline, and turn into an invoice draft. */
class ConvertQuote
{
    public function status(SalesDocument $quote, string $status, int $userId): SalesDocument
    {
        $allowed = ['sent' => ['draft'], 'accepted' => ['draft', 'sent'], 'declined' => ['draft', 'sent']];
        if (! $quote->isQuote() || ! in_array($quote->status, $allowed[$status] ?? [], true)) {
            throw ValidationException::withMessages(['status' => __('This quotation cannot move to that state.')]);
        }

        return DB::transaction(function () use ($quote, $status, $userId) {
            $quote->number ??= SaveDocument::nextNumber('quote');
            $quote->status = $status;
            $quote->save();
            Audit::log('quote.'.$status, $quote, ['number' => $quote->number], $userId);

            return $quote;
        });
    }

    public function __invoke(SalesDocument $quote, int $userId): SalesDocument
    {
        if (! $quote->isQuote() || in_array($quote->status, ['declined', 'invoiced'], true)) {
            throw ValidationException::withMessages(['status' => __('This quotation cannot be invoiced.')]);
        }

        return DB::transaction(function () use ($quote, $userId) {
            $quote->number ??= SaveDocument::nextNumber('quote');
            $quote->status = 'invoiced';
            $quote->save();
            $invoice = $quote->replicate(['number', 'status', 'paid', 'posted_at', 'cost'])->fill([
                'kind' => 'invoice', 'status' => 'draft', 'quote_id' => $quote->id, 'user_id' => $userId,
                'issue_date' => now(config('pos.timezone', 'UTC'))->toDateString(), 'due_date' => null,
            ]);
            $invoice->save();
            foreach ($quote->lines as $line) {
                $invoice->lines()->create($line->replicate(['sales_document_id'])->toArray());
            }

            return $invoice;
        });
    }
}
