<?php

namespace Modules\Messaging\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Modules\Messaging\Support\SmsSettings;
use Throwable;

/** Sends one text message through the shop's SMS company. */
class Sms
{
    /** @return array{ok: bool, error: ?string} $to is digits with the country code (9647…) */
    public function send(SmsSettings $s, string $to, string $text): array
    {
        try {
            $response = $s->driver === 'twilio' ? $this->twilio($s, $to, $text) : $this->http($s, $to, $text);
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }

        return $response->successful()
            ? ['ok' => true, 'error' => null]
            : ['ok' => false, 'error' => (string) ($response->json('message') ?? $response->json('error') ?? 'HTTP '.$response->status())];
    }

    private function http(SmsSettings $s, string $to, string $text): Response
    {
        $inUrl = ['{to}' => rawurlencode($to), '{to_plus}' => rawurlencode('+'.$to), '{message}' => rawurlencode($text), '{from}' => rawurlencode((string) $s->from)];
        $url = strtr((string) $s->url, $inUrl);
        $request = Http::timeout(20)->acceptJson();
        if ($s->authHeader && $s->secret) {
            $request = $request->withHeaders([$s->authHeader => $s->secret]);
        }
        if ($s->method === 'GET') {
            return $request->get($url);
        }
        $template = $s->body ?: '{"to":"{to}","message":"{message}"}';
        $json = fn (string $v) => substr(json_encode($v, JSON_UNESCAPED_UNICODE), 1, -1);
        $body = strtr($template, ['{to}' => $json($to), '{to_plus}' => $json('+'.$to), '{message}' => $json($text), '{from}' => $json((string) $s->from)]);

        return $request->withBody($body, 'application/json')->post($url);
    }

    private function twilio(SmsSettings $s, string $to, string $text): Response
    {
        return Http::timeout(20)->asForm()->withBasicAuth((string) $s->account, (string) $s->secret)
            ->post('https://api.twilio.com/2010-04-01/Accounts/'.rawurlencode((string) $s->account).'/Messages.json', [
                'To' => '+'.$to, 'From' => $s->from, 'Body' => $text,
            ]);
    }
}
