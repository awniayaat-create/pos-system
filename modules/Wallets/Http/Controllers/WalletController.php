<?php

namespace Modules\Wallets\Http\Controllers;

use App\Core\Audit\Audit;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Modules\Wallets\Models\WalletPayment;
use Modules\Wallets\Services\Gateways;
use RuntimeException;

/** The cashier asks a gateway (ZainCash, Qi Card) for a payment and waits while the customer pays on their phone. */
class WalletController extends Controller
{
    private const NAMES = ['zaincash' => 'ZainCash', 'qicard' => 'Qi Card'];

    public function __construct(private Gateways $gateways) {}

    public function start(Request $request, string $provider): JsonResponse
    {
        $data = $request->validate(['amount' => ['required', 'integer', 'min:250', 'max:100000000'], 'order_uid' => ['required', 'uuid']]);
        $gateway = $this->gateways->get($provider);
        abort_unless($gateway?->configured(), 422, __(':name is not set up on the server.', ['name' => __(self::NAMES[$provider] ?? $provider)]));
        $payment = WalletPayment::create(['provider' => $provider, 'order_uid' => $data['order_uid'], 'amount' => $data['amount'], 'user_id' => $request->user()->id]);
        try {
            $started = $gateway->start($data['amount'], 'POS-'.$payment->id, route('wallets.return', $provider));
        } catch (RuntimeException $e) {
            $payment->update(['status' => 'failed']);
            Log::warning('Wallet gateway start failed', ['provider' => $provider, 'message' => $e->getMessage()]);

            return response()->json(['message' => __(':name refused the request: :reason', ['name' => __(self::NAMES[$provider]), 'reason' => $e->getMessage()])], 502);
        }
        $payment->update(['external_id' => $started['id']]);

        return response()->json(['id' => $payment->id, 'transaction' => $started['id'], 'url' => $started['url']]);
    }

    public function status(Request $request, WalletPayment $payment): JsonResponse
    {
        abort_unless($payment->user_id === $request->user()->id || $request->user()->hasPermission('pos.refund'), 403);
        if ($payment->status === 'pending' && $payment->external_id && ($gateway = $this->gateways->get($payment->provider))) {
            $this->settle($payment, $gateway->status($payment->external_id));
        }

        return response()->json(['status' => $payment->status, 'transaction' => $payment->external_id, 'amount' => $payment->amount, 'provider' => $payment->provider]);
    }

    /** Where the gateway sends the customer's browser after paying. */
    public function back(Request $request, string $provider)
    {
        $result = $this->gateways->get($provider)?->fromRedirect($request->query());
        if ($result && ($payment = WalletPayment::where('provider', $provider)->where('external_id', $result['id'])->first()) && $payment->status === 'pending') {
            $this->settle($payment, $result['status']);
        }

        return response(__($result && $result['status'] === 'paid' ? 'Paid. You can close this page.' : 'The payment did not go through.'));
    }

    private function settle(WalletPayment $payment, string $status): void
    {
        if ($status === 'pending') {
            return;
        }
        $payment->update(['status' => $status]);
        $status === 'paid' && Audit::log('wallet.paid', $payment, ['provider' => $payment->provider, 'amount' => $payment->amount, 'transaction' => $payment->external_id]);
    }
}
