<?php

namespace Modules\Wallets\Services\Gateways;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Qi Card payment gateway (Qi's developers gate): HTTP Basic auth with the terminal's user and
 * password, the terminal id on every request (X-Terminal-Id).
 *   POST {base}/payment → paymentId + formUrl (the till shows formUrl as a QR)
 *   GET  {base}/payment/{paymentId}/status → status (SUCCESS, FAILED, CREATED, ...)
 * Qi gives the credentials and the production base URL to the merchant; the default is the sandbox.
 */
class QiCard implements WalletGateway
{
    public const SANDBOX = 'https://uat-sandbox-3ds-api.qi.iq/api/v1';

    public function configured(): bool
    {
        return filled(config('services.qicard.username')) && filled(config('services.qicard.password')) && filled(config('services.qicard.terminal_id'));
    }

    public function base(): string
    {
        return rtrim((string) (config('services.qicard.base_url') ?: self::SANDBOX), '/');
    }

    public function start(int $amount, string $reference, string $returnUrl): array
    {
        $response = $this->client()->post($this->base().'/payment', array_filter([
            'requestId' => $reference,
            'amount' => $amount,
            'currency' => 'IQD',
            'locale' => 'ar_IQ',
            'finishPaymentUrl' => $returnUrl,
            'notificationUrl' => config('services.qicard.notification_url'),
        ]));
        $id = $response->json('paymentId');
        $url = $response->json('formUrl');
        if (! $response->successful() || ! $id || ! $url) {
            throw new RuntimeException((string) ($response->json('error.description') ?? $response->json('message') ?? 'Qi Card did not answer.'));
        }

        return ['id' => (string) $id, 'url' => (string) $url];
    }

    public function status(string $id): string
    {
        $response = $this->client()->get($this->base().'/payment/'.rawurlencode($id).'/status');

        return $response->successful() ? ZainCashLegacy::normalise((string) $response->json('status')) : 'pending';
    }

    /** Qi's return carries no signature we can check, so the status always comes from asking Qi. */
    public function fromRedirect(array $query): ?array
    {
        $id = (string) ($query['paymentId'] ?? '');

        return $id !== '' ? ['id' => $id, 'status' => $this->status($id)] : null;
    }

    private function client(): PendingRequest
    {
        return Http::withBasicAuth((string) config('services.qicard.username'), (string) config('services.qicard.password'))
            ->withHeaders(['X-Terminal-Id' => (string) config('services.qicard.terminal_id')])
            ->acceptJson()->asJson()->timeout(20);
    }
}
