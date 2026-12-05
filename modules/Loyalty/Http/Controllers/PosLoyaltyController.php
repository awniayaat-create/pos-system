<?php

namespace Modules\Loyalty\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Modules\Loyalty\Services\GiftCards;
use Modules\Loyalty\Services\PointsLedger;

/** What the cashier screen asks before taking a gift card or points. */
class PosLoyaltyController extends Controller
{
    public function card(string $code, GiftCards $cards): JsonResponse
    {
        $card = $cards->find($code);

        return $card
            ? response()->json(['card' => $card->toPos()])
            : response()->json(['message' => __('No gift card has this code.')], 404);
    }

    public function points(int $customer, PointsLedger $ledger): JsonResponse
    {
        return response()->json(['customer_id' => $customer, 'points' => $ledger->balance($customer)]);
    }
}
