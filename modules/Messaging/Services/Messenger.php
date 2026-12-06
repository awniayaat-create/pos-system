<?php

namespace Modules\Messaging\Services;

use App\Core\Money\Money;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Modules\Customers\Data\CustomerData;
use Modules\Messaging\Contracts\MessageSender;
use Modules\Messaging\Support\MessagingSettings;
use Modules\Messaging\Support\SmsSettings;
use Modules\Messaging\Support\WhatsApp;
use Throwable;

/**
 * Builds the texts (digital receipt, debt reminder) and sends them: as a wa.me link the
 * person opens, straight from the shop's number with the Cloud API when it is set up, or
 * as an SMS (always, or when WhatsApp fails) when the shop has an SMS company.
 */
class Messenger implements MessageSender
{
    public function __construct(private Sms $sms) {}

    /** Can a message go out with nobody pressing send (WhatsApp Cloud API or SMS always)? */
    public function automatic(): bool
    {
        return MessagingSettings::current()->cloud() || SmsSettings::current()->always();
    }

    public function shop(): string
    {
        return (string) (Setting::get('company.name') ?: config('app.name'));
    }

    public function receiptLink(string $uuid): string
    {
        return route('receipt.show', $uuid);
    }

    /** No expiry: the customer can open their statement any time; a new link is made per message anyway. */
    public function statementLink(int $customerId): string
    {
        return URL::signedRoute('statement.show', ['customer' => $customerId]);
    }

    public function receiptText(string $uuid, string $number, int $total): string
    {
        return WhatsApp::fill(MessagingSettings::current()->receiptText, [
            'shop' => $this->shop(), 'number' => $number, 'total' => Money::format($total), 'link' => $this->receiptLink($uuid),
        ]);
    }

    public function debtText(CustomerData $customer): string
    {
        return WhatsApp::fill(MessagingSettings::current()->debtText, [
            'shop' => $this->shop(), 'name' => $customer->name, 'balance' => Money::format($customer->balance), 'link' => $this->statementLink($customer->id),
        ]);
    }

    /**
     * Sends one message. With the Cloud API it goes now; otherwise the result carries a wa.me link to open.
     * Business-started messages outside a 24-hour chat need an approved template ($template: name and its {{1}}, {{2}}… values).
     *
     * @return array{ok: bool, channel: string, link: ?string, error: ?string}
     */
    public function send(?string $phone, string $text, string $kind, ?int $customerId = null, ?int $userId = null, ?array $template = null, bool $forceLink = false): array
    {
        $to = WhatsApp::normalize($phone);
        if (! $to) {
            return ['ok' => false, 'channel' => 'link', 'link' => null, 'error' => __('No valid phone number.')];
        }
        $settings = MessagingSettings::current();
        $sms = SmsSettings::current();
        $log = fn (string $channel, string $status, ?string $error = null) => DB::table('messages')->insert([
            'customer_id' => $customerId, 'phone' => $to, 'kind' => $kind, 'body' => $text, 'channel' => $channel,
            'status' => $status, 'error' => $error ? mb_substr($error, 0, 250) : null, 'user_id' => $userId, 'created_at' => now(),
        ]);

        $bySms = function (?string $whatsAppError = null) use ($sms, $to, $text, $log) {
            $result = $this->sms->send($sms, $to, $text);
            $log('sms', $result['ok'] ? 'sent' : 'failed', $result['error']);

            return ['ok' => $result['ok'], 'channel' => 'sms', 'link' => $result['ok'] ? null : WhatsApp::link($to, $text), 'error' => $result['error'] ?? $whatsAppError];
        };

        if (! $forceLink && $sms->always()) {
            return $bySms();
        }
        if ($forceLink || ! $settings->cloud()) {
            $log('link', 'opened');

            return ['ok' => true, 'channel' => 'link', 'link' => WhatsApp::link($to, $text), 'error' => null];
        }

        $payload = ['messaging_product' => 'whatsapp', 'to' => $to];
        $payload += $template
            ? ['type' => 'template', 'template' => ['name' => $template['name'], 'language' => ['code' => $template['language'] ?? 'ar'],
                'components' => [['type' => 'body', 'parameters' => array_map(fn ($v) => ['type' => 'text', 'text' => (string) $v], $template['values'])]]]]
            : ['type' => 'text', 'text' => ['preview_url' => true, 'body' => $text]];
        try {
            $response = Http::withToken($settings->token)->acceptJson()->timeout(20)
                ->post('https://graph.facebook.com/v21.0/'.$settings->phoneId.'/messages', $payload);
            if ($response->failed()) {
                $error = $response->json('error.message') ?? 'HTTP '.$response->status();
                $log('cloud', 'failed', $error);

                return $sms->fallback() ? $bySms($error) : ['ok' => false, 'channel' => 'cloud', 'link' => WhatsApp::link($to, $text), 'error' => $error];
            }
        } catch (Throwable $e) {
            $log('cloud', 'failed', $e->getMessage());

            return $sms->fallback() ? $bySms($e->getMessage()) : ['ok' => false, 'channel' => 'cloud', 'link' => WhatsApp::link($to, $text), 'error' => $e->getMessage()];
        }
        $log('cloud', 'sent');

        return ['ok' => true, 'channel' => 'cloud', 'link' => null, 'error' => null];
    }

    /** A debt reminder; through the Cloud API it uses the approved template when one is named. */
    public function remindDebt(CustomerData $customer, ?int $userId = null, bool $forceLink = false): array
    {
        $settings = MessagingSettings::current();
        $template = $settings->debtTemplate ? ['name' => $settings->debtTemplate, 'values' => [$customer->name, Money::format($customer->balance), $this->statementLink($customer->id)]] : null;

        return $this->send($customer->phone, $this->debtText($customer), 'debt', $customer->id, $userId, $template, $forceLink);
    }

    /** @return array<int, string> customer id => when they were last reminded */
    public function lastReminders(array $customerIds): array
    {
        return DB::table('messages')->where('kind', 'debt')->whereIn('customer_id', $customerIds)->where('status', '!=', 'failed')
            ->groupBy('customer_id')->selectRaw('customer_id, MAX(created_at) as at')->pluck('at', 'customer_id')->all();
    }
}
