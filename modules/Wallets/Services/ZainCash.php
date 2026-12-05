<?php

namespace Modules\Wallets\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * ZainCash merchant gateway (the msisdn + merchant id + secret API): a signed request
 * gives a transaction id, the customer pays on ZainCash's page (we show it as a QR),
 * and we ask for the transaction's status until it is paid.
 */
class ZainCash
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

        return $this->normalise($response->successful() ? (string) $response->json('status') : 'pending');
    }

    /** The token ZainCash puts on the redirect after paying. @return ?array{id: string, status: string, order_id: ?string} */
    public function fromRedirect(string $token): ?array
    {
        $data = Jwt::decode($token, (string) config('services.zaincash.secret'));

        return $data ? ['id' => (string) ($data['id'] ?? ''), 'status' => $this->normalise((string) ($data['status'] ?? '')), 'order_id' => $data['orderid'] ?? $data['orderId'] ?? null] : null;
    }

    private function normalise(string $status): string
    {
        return match (strtolower($status)) {
            'success', 'completed' => 'paid',
            'failed', 'cancel', 'cancelled', 'expired' => 'failed',
            default => 'pending',
        };
    }
}
