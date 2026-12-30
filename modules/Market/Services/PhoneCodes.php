<?php

namespace Modules\Market\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Modules\Messaging\Contracts\MessageSender;

/** Six-digit codes that prove a phone number, sent by WhatsApp or SMS once the shop has set one of them up. */
class PhoneCodes
{
    private const TRIES = 5;

    public function __construct(private MessageSender $messages) {}

    public function required(): bool
    {
        return $this->messages->automatic();
    }

    /** @return bool whether a code is needed (and was sent) */
    public function send(string $phone): bool
    {
        if (! $this->required()) {
            return false;
        }
        if (Cache::add("market.code.wait.$phone", true, 45)) { // one message a minute, however often it is tapped
            $code = (string) random_int(100000, 999999);
            Cache::put("market.code.$phone", ['hash' => Hash::make($code), 'tries' => 0], now()->addMinutes(10));
            $text = __('Your code for :shop is :code', ['shop' => __('Wameed delivery'), 'code' => $code]);
            $sent = $this->messages->send($phone, $text, 'code');
            if (! $sent['ok']) {
                Cache::forget("market.code.wait.$phone");
                abort(503, __('The code could not be sent: try again.'));
            }
        }

        return true;
    }

    public function check(string $phone, string $code): bool
    {
        $saved = Cache::get("market.code.$phone");
        if (! $saved || $saved['tries'] >= self::TRIES) {
            return false;
        }
        if (! Hash::check($code, $saved['hash'])) {
            Cache::put("market.code.$phone", ['tries' => $saved['tries'] + 1] + $saved, now()->addMinutes(10));

            return false;
        }
        Cache::forget("market.code.$phone");

        return true;
    }
}
