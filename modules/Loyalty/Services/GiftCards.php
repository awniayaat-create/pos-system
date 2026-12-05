<?php

namespace Modules\Loyalty\Services;

use App\Core\Audit\Audit;
use Illuminate\Support\Facades\DB;
use Modules\Loyalty\Models\GiftCard;
use Modules\Loyalty\Models\GiftCardMove;

class GiftCards
{
    /** Letters and digits that cannot be mistaken for each other when read aloud or typed. */
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function find(?string $code): ?GiftCard
    {
        $code = GiftCard::normalize($code);

        return $code === '' ? null : GiftCard::where('code', $code)->first();
    }

    public function issue(int $amount, int $userId, array $attributes = []): GiftCard
    {
        return DB::transaction(function () use ($amount, $userId, $attributes) {
            $code = GiftCard::normalize($attributes['code'] ?? '') ?: $this->newCode();
            $card = GiftCard::create([
                'code' => $code, 'initial_amount' => $amount, 'balance' => 0, 'issued_by' => $userId,
                'customer_id' => $attributes['customer_id'] ?? null, 'expires_on' => $attributes['expires_on'] ?? null,
                'note' => $attributes['note'] ?? null,
            ]);
            $this->move($card, $amount, 'issue', null, $userId);
            Audit::log('giftcard.issued', null, ['code' => $card->code, 'amount' => $amount], $userId);

            return $card->fresh();
        });
    }

    /** Changes a card's balance by a move (+ adds, - spends), under a row lock. */
    public function move(GiftCard $card, int $amount, string $reason, ?int $orderId, ?int $userId, ?string $note = null): GiftCardMove
    {
        return DB::transaction(function () use ($card, $amount, $reason, $orderId, $userId, $note) {
            $locked = GiftCard::whereKey($card->id)->lockForUpdate()->first();
            $locked->balance += $amount;
            $locked->save();

            return GiftCardMove::create([
                'gift_card_id' => $card->id, 'pos_order_id' => $orderId, 'amount' => $amount,
                'reason' => $reason, 'note' => $note, 'user_id' => $userId,
            ]);
        });
    }

    private function newCode(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < 12; $i++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
        } while (GiftCard::where('code', $code)->exists());

        return $code;
    }
}
