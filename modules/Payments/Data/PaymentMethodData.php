<?php

namespace Modules\Payments\Data;

use Modules\Payments\Enums\PaymentType;

final class PaymentMethodData
{
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly PaymentType $type,
        public readonly bool $isActive,
        public readonly ?string $currency = null,
        public readonly ?string $wallet = null,        // qicard | zaincash | fastpay | fib | other
        public readonly ?string $merchantQr = null,    // what the shop's QR says, for the customer to scan
        public readonly bool $requireReference = false, // the cashier types the transfer's number
        public readonly ?string $journalCode = null,    // the account it posts to (Accounting), by code
    ) {}

    /** Wallets the shop can name on a transfer method. */
    public const WALLETS = ['qicard', 'zaincash', 'fastpay', 'fib', 'asiahawala', 'other'];

    public function toArray(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'type' => $this->type->value, 'is_active' => $this->isActive, 'currency' => $this->currency,
            'wallet' => $this->wallet, 'merchant_qr' => $this->merchantQr, 'require_reference' => $this->requireReference];
    }
}
