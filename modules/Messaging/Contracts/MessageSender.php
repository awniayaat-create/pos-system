<?php

namespace Modules\Messaging\Contracts;

/** Other modules (installments) send WhatsApp messages through this. */
interface MessageSender
{
    /**
     * With the Cloud API set up the message goes now; otherwise the result has a wa.me link to open.
     *
     * @return array{ok: bool, channel: string, link: ?string, error: ?string}
     */
    public function send(?string $phone, string $text, string $kind, ?int $customerId = null, ?int $userId = null, ?array $template = null, bool $forceLink = false): array;

    /** Can a message go out with nobody pressing send (WhatsApp Cloud API or SMS always)? */
    public function automatic(): bool;

    /** The shop's name as messages sign it. */
    public function shop(): string;
}
