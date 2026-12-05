<?php

namespace Modules\Messaging\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Messaging\Services\Messenger;

/** The till sends a digital receipt through the Cloud API (with link mode the screen opens WhatsApp itself). */
class PosMessagingController extends Controller
{
    public function receipt(Request $request, Messenger $messenger): JsonResponse
    {
        $data = $request->validate([
            'uuid' => ['required', 'uuid'],
            'phone' => ['required', 'string', 'max:40'],
            'number' => ['required', 'string', 'max:64'],
            'total' => ['required', 'integer'],
            'customer_id' => ['nullable', 'integer'],
        ]);

        return response()->json($messenger->send($data['phone'], $messenger->receiptText($data['uuid'], $data['number'], $data['total']), 'receipt', $data['customer_id'] ?? null, $request->user()->id));
    }
}
