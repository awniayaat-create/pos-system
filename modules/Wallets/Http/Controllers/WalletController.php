<?php

namespace Modules\Wallets\Http\Controllers;

use App\Core\Audit\Audit;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Modules\Wallets\Models\WalletPayment;
use Modules\Wallets\Services\ZainCash;
use RuntimeException;

/** The cashier asks ZainCash for a payment and waits while the customer pays on their phone. */
class WalletController extends Controller
{
    public function __construct(private ZainCash $zaincash) {}

    public function start(Request $request): JsonResponse
    {
        $data = $request->validate(['amount' => ['required', 'integer', 'min:250', 'max:100000000'], 'order_uid' => ['required', 'uuid']]);
        abort_unless($this->zaincash->configured(), 422, __('ZainCash is not set up on the server.'));
        $payment = WalletPayment::create(['provider' => 'zaincash', 'order_uid' => $data['order_uid'], 'amount' => $data['amount'], 'user_id' => $request->user()->id]);
        try {
            $started = $this->zaincash->start($data['amount'], 'POS-'.$payment->id, route('wallets.zaincash.return'));
        } catch (RuntimeException $e) {
            $payment->update(['status' => 'failed']);
            Log::warning('ZainCash start failed', ['message' => $e->getMessage()]);

            return response()->json(['message' => __('ZainCash refused the request: :reason', ['reason' => $e->getMessage()])], 502);
        }
        $payment->update(['external_id' => $started['id']]);

        return response()->json(['id' => $payment->id, 'transaction' => $started['id'], 'url' => $started['url']]);
    }

    public function status(Request $request, WalletPayment $payment): JsonResponse
    {
        abort_unless($payment->user_id === $request->user()->id || $request->user()->hasPermission('pos.refund'), 403);
        if ($payment->status === 'pending' && $payment->external_id) {
            $status = $this->zaincash->status($payment->external_id);
            if ($status !== 'pending') {
                $payment->update(['status' => $status]);
                $status === 'paid' && Audit::log('wallet.paid', $payment, ['provider' => 'zaincash', 'amount' => $payment->amount, 'transaction' => $payment->external_id]);
            }
        }

        return response()->json(['status' => $payment->status, 'transaction' => $payment->external_id, 'amount' => $payment->amount]);
    }

    /** Where ZainCash sends the customer's browser after paying. */
    public function back(Request $request)
    {
        $result = $this->zaincash->fromRedirect((string) $request->query('token'));
        if ($result && ($payment = WalletPayment::where('provider', 'zaincash')->where('external_id', $result['id'])->first()) && $payment->status === 'pending') {
            $payment->update(['status' => $result['status']]);
        }

        return response(__($result && $result['status'] === 'paid' ? 'Paid. You can close this page.' : 'The payment did not go through.'));
    }
}
