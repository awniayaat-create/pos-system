<?php

namespace Modules\Sessions\Data;

final class ConfigData
{
    /** @param  list<int>  $paymentMethodIds */
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly string $code,
        public readonly ?string $receiptHeader,
        public readonly ?string $receiptFooter,
        public readonly array $paymentMethodIds,
        public readonly array $options = [],
    ) {}

    public function toArray(): array
    {
        return [
            'id' => $this->id, 'name' => $this->name, 'code' => $this->code,
            'receipt_header' => $this->receiptHeader, 'receipt_footer' => $this->receiptFooter,
            'payment_method_ids' => $this->paymentMethodIds, 'options' => $this->options,
        ];
    }
}
