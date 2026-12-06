<?php

namespace Modules\Wallets\Services\Gateways;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Modules\Wallets\Services\Jwt;
use RuntimeException;

/**
 * ZainCash payment gateway API v2 (docs.zaincash.iq), the one ZainCash gives new merchants:
 *   1. POST /oauth2/token (client_credentials, scope "payment:read payment:write") → bearer token, cached
 *   2. POST /api/v2/payment-gateway/transaction/init → transactionDetails.transactionId + redirectUrl
 *   3. the customer pays on redirectUrl (the till shows it as a QR)
 *   4. GET /api/v2/payment-gateway/transaction/inquiry/{id} → status, asked until it is final
 * The customer's browser comes back to successUrl/failureUrl with ?token=<JWT signed with the API key>.
 * The base URL is the UAT host until ZainCash gives the production one at onboarding.
 */
class ZainCashV2 implements WalletGateway
{
    public const UAT = 'https://pg-api-uat.zaincash.iq';

    public function configured(): bool
    {
        return filled(config('services.zaincash.client_id')) && filled(config('services.zaincash.client_secret'));
    }

    public function base(): string
    {
        return rtrim((string) (config('services.zaincash.base_url') ?: self::UAT), '/');
    }

    public function start(int $amount, string $reference, string $returnUrl): array
    {
        $response = $this->client()->post($this->base().'/api/v2/payment-gateway/transaction/init', [
            'language' => 'ar',
            'externalReferenceId' => $reference,
            'orderId' => $reference,
            'serviceType' => (string) config('services.zaincash.service_type', 'POS'),
            'amount' => ['value' => $amount, 'currency' => 'IQD'],
            'redirectUrls' => ['successUrl' => $returnUrl, 'failureUrl' => $returnUrl],
        ]);
        $id = $response->json('transactionDetails.transactionId') ?? $response->json('transactionId');
        $url = $response->json('redirectUrl');
        if (! $response->successful() || ! $id || ! $url) {
            throw new RuntimeException((string) ($response->json('message') ?? $response->json('error.message') ?? $response->json('error_description') ?? 'ZainCash did not answer.'));
        }

        return ['id' => (string) $id, 'url' => (string) $url];
    }

    public function status(string $id): string
    {
        $response = $this->client()->get($this->base().'/api/v2/payment-gateway/transaction/inquiry/'.rawurlencode($id));
        if (! $response->successful()) {
            return 'pending';
        }

        return ZainCashLegacy::normalise((string) ($response->json('status') ?? $response->json('transactionDetails.status') ?? ''));
    }

    public function fromRedirect(array $query): ?array
    {
        $key = (string) config('services.zaincash.api_key');
        $data = $key !== '' ? Jwt::decode((string) ($query['token'] ?? ''), $key) : null;
        if (! $data) {
            return null;
        }
        $details = $data['data'] ?? $data;

        return [
            'id' => (string) ($details['transactionId'] ?? $details['transactionDetails']['transactionId'] ?? $details['id'] ?? ''),
            'status' => ZainCashLegacy::normalise((string) ($details['status'] ?? $details['currentStatus'] ?? '')),
        ];
    }

    private function client(): PendingRequest
    {
        return Http::withToken($this->token())->acceptJson()->asJson()->timeout(20);
    }

    private function token(): string
    {
        $key = 'wallets.zaincash.token.'.md5((string) config('services.zaincash.client_id').$this->base());
        if ($token = Cache::get($key)) {
            return $token;
        }
        $response = Http::asForm()->acceptJson()->timeout(15)->post($this->base().'/oauth2/token', [
            'grant_type' => 'client_credentials',
            'client_id' => config('services.zaincash.client_id'),
            'client_secret' => config('services.zaincash.client_secret'),
            'scope' => 'payment:read payment:write',
        ]);
        $token = $response->json('access_token');
        if (! $response->successful() || ! $token) {
            throw new RuntimeException((string) ($response->json('error_description') ?? $response->json('message') ?? 'ZainCash refused the merchant credentials.'));
        }
        Cache::put($key, $token, max(60, (int) $response->json('expires_in', 3600) - 60));

        return $token;
    }
}
