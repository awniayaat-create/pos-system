<?php

namespace Modules\Wallets\Services\Gateways;

/**
 * An online wallet or card gateway the till can ask for a payment: it gives back a
 * payment page (shown as a QR on the till), and we ask for its status until it is paid.
 */
interface WalletGateway
{
    /** Is the server set up with this gateway's credentials? */
    public function configured(): bool;

    /** @return array{id: string, url: string} the gateway's transaction id and its payment page */
    public function start(int $amount, string $reference, string $returnUrl): array;

    /** @return string paid | pending | failed */
    public function status(string $id): string;

    /**
     * What the gateway put on the customer's way back (signed token or query), when it can be trusted.
     *
     * @param  array<string, mixed>  $query
     * @return ?array{id: string, status: string}
     */
    public function fromRedirect(array $query): ?array;
}
