<?php

namespace Modules\Wallets\Services\Gateways;

use Illuminate\Support\Facades\Http;
use Modules\Wallets\Services\Jwt;
use RuntimeException;

/**
 * ZainCash's first merchant API (msisdn + merchant id + secret), for merchants who still
 * have those credentials; new merchants get the v2 API (ZainCashV2). A signed request
 * gives a transaction id, the customer pays on ZainCash's page (we show it as a QR),
 * and we ask for the transaction's status until it is paid.
 */
class ZainCashLegacy implements WalletGateway
{
    public function configured(): bool
    {
        return filled(config('services.zaincash.msisdn')) && filled(config('services.zaincash.merchant_id')) && filled(config('services.zaincash.secret'));
    }

    public function base(): string
    {
        return config('services.zaincash.live') ? 'https://api.zaincash.iq' : 'https://test.zaincash.iq';
    }

    /** @return array{id: string, url: string} */
    public function start(int $amount, string $orderId, string $redirectUrl): array
    {
        $now = time();
        $token = Jwt::encode([
            'amount' => $amount, 'serviceType' => config('services.zaincash.service_type', 'POS'), 'msisdn' => (int) config('services.zaincash.msisdn'),
            'orderId' => $orderId, 'redirectUrl' => $redirectUrl, 'iat' => $now, 'exp' => $now + 60 * 60 * 4,
        ], config('services.zaincash.secret'));

        $response = Http::asForm()->timeout(15)->post($this->base().'/transaction/init', [
            'token' => $token, 'merchantId' => config('services.zaincash.merchant_id'), 'lang' => 'ar',
        ]);
        $id = $response->json('id');
        if (! $response->successful() || ! $id) {
            throw new RuntimeException($response->json('err.msg') ?? $response->json('msg') ?? 'ZainCash did not answer.');
        }

        return ['id' => (string) $id, 'url' => $this->base().'/transaction/pay?id='.urlencode($id)];
    }

    /** @return string paid | pending | failed */
    public function status(string $id): string
    {
        $now = time();
        $token = Jwt::encode(['id' => $id, 'msisdn' => (int) config('services.zaincash.msisdn'), 'iat' => $now, 'exp' => $now + 60 * 60 * 4], config('services.zaincash.secret'));
        $response = Http::asForm()->timeout(15)->post($this->base().'/transaction/get', ['token' => $token, 'merchantId' => config('services.zaincash.merchant_id')]);

        return self::normalise($response->successful() ? (string) $response->json('status') : 'pending');
    }

    /** The token ZainCash puts on the redirect after paying. */
    public function fromRedirect(array $query): ?array
    {
        $data = Jwt::decode((string) ($query['token'] ?? ''), (string) config('services.zaincash.secret'));

        return $data ? ['id' => (string) ($data['id'] ?? ''), 'status' => self::normalise((string) ($data['status'] ?? ''))] : null;
    }

    public static function normalise(string $status): string
    {
        return match (strtolower($status)) {
            'success', 'completed' => 'paid',
            'failed', 'cancel', 'cancelled', 'canceled', 'expired', 'rejected', 'declined' => 'failed',
            default => 'pending',
        };
    }
}
