<?php

namespace Modules\Messaging\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\Customers\Models\Customer;
use Modules\Customers\Services\CustomerLedger;
use Modules\Messaging\Services\Messenger;
use Modules\Messaging\Support\MessagingSettings;
use Modules\Messaging\Support\SmsSettings;
use Modules\Messaging\Support\WhatsApp;
use Tests\Support\PosFixtures;
use Tests\TestCase;

class MessagingTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    public function test_phone_numbers_and_links(): void
    {
        foreach (['0770 123 4567', '+964 770 123 4567', '00964-770-123-4567', '7701234567'] as $n) {
            $this->assertSame('9647701234567', WhatsApp::normalize($n));
        }
        $this->assertNull(WhatsApp::normalize('12'));
        $this->assertSame('https://wa.me/9647701234567?text=%D9%88%D8%B5%D9%84%2012', WhatsApp::link('07701234567', 'وصل 12'));
    }

    public function test_the_digital_receipt_opens_without_login_once_the_order_is_in(): void
    {
        $cashier = User::factory()->role('manager')->create();
        $session = $this->openSession($cashier);
        $uuid = (string) Str::uuid();

        $this->get(route('receipt.show', $uuid))->assertOk()->assertInertia(fn ($p) => $p->component('Messaging::PublicReceipt', false)->where('receipt', null));

        $this->actingAs($cashier)->postJson(route('pos.orders.sync'), ['orders' => [
            ['client_uuid' => $uuid] + $this->orderPayload($session, [$this->line($this->product(7500), '2')]),
        ]])->assertOk();
        auth()->logout();

        $this->get(route('receipt.show', $uuid))->assertOk()
            ->assertInertia(fn ($p) => $p->component('Messaging::PublicReceipt', false)->where('receipt.total', 15000)->has('receipt.lines', 1));
        $this->get('/r/not-a-uuid')->assertNotFound();
    }

    public function test_debt_reminders_link_to_a_signed_statement(): void
    {
        $manager = User::factory()->role('manager')->create();
        $customer = Customer::factory()->create(['name' => 'Ali', 'phone' => '0770 123 4567']);
        app(CustomerLedger::class)->post($customer->id, 'opening', 25000, ['note' => 'old debt']);

        $this->actingAs($manager)->get(route('admin.messaging.debtors'))->assertOk()
            ->assertInertia(fn ($p) => $p->component('Messaging::Debtors', false)->where('total', 25000)->where('debtors.0.can_message', true));

        $result = $this->actingAs($manager)->postJson(route('admin.messaging.remind', $customer->id))->assertOk()->json();
        $this->assertSame('link', $result['channel']);
        $this->assertStringStartsWith('https://wa.me/9647701234567?text=', $result['link']);
        $text = rawurldecode(substr($result['link'], strpos($result['link'], '=') + 1));
        $this->assertStringContainsString('Ali', $text);
        preg_match('#https?://\S+/s/\d+\?signature=\S+#', $text, $m);
        $this->assertNotEmpty($m, $text);

        auth()->logout();
        $this->get($m[0])->assertOk()->assertInertia(fn ($p) => $p->component('Messaging::PublicStatement', false)->where('customer.balance', 25000));
        $this->get(route('statement.show', $customer->id))->assertForbidden(); // no signature
        $this->assertSame(1, DB::table('messages')->where('kind', 'debt')->count());
    }

    public function test_cloud_api_sends_with_the_template_and_logs_failures(): void
    {
        MessagingSettings::save(['driver' => 'cloud', 'cloud_token' => 'tok', 'cloud_phone_id' => '123456', 'debt_template' => 'debt_reminder', 'auto_remind' => true]);
        Http::fake(['graph.facebook.com/*' => fn ($r) => $r['to'] === '9647702222222' ? Http::response(['error' => ['message' => 'Bad number']], 400) : Http::response(['messages' => [['id' => 'x']]])]);
        $a = Customer::factory()->create(['phone' => '07701111111']);
        $b = Customer::factory()->create(['phone' => '07702222222']);
        app(CustomerLedger::class)->post($a->id, 'opening', 9000);
        app(CustomerLedger::class)->post($b->id, 'opening', 5000);

        $this->artisan('messaging:remind-debts')->assertSuccessful();

        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer tok') && $r['type'] === 'template' && $r['template']['name'] === 'debt_reminder' && $r['to'] === '9647701111111');
        $this->assertSame(['failed', 'sent'], DB::table('messages')->orderBy('status')->pluck('status')->all());

        // Reminded within the week: not again; the failed one is tried again.
        $this->artisan('messaging:remind-debts')->assertSuccessful();
        $this->assertSame(1, DB::table('messages')->where('customer_id', $a->id)->count());
        $this->assertSame(2, DB::table('messages')->where('customer_id', $b->id)->count());
    }

    public function test_sms_always_goes_through_any_company_api_with_the_text_filled_in(): void
    {
        SmsSettings::save(['sms_mode' => 'always', 'sms_driver' => 'http', 'sms_url' => 'https://sms.example.iq/api/send', 'sms_method' => 'POST',
            'sms_body' => '{"phone":"{to_plus}","text":"{message}","sender":"{from}"}', 'sms_auth_header' => 'Authorization', 'sms_secret' => 'Bearer k1', 'sms_from' => 'NUQTA']);
        Http::fake(['sms.example.iq/*' => Http::response(['status' => 'ok'])]);
        $customer = Customer::factory()->create(['phone' => '0770 111 1111', 'name' => 'سعد "أبو علي"']);
        app(CustomerLedger::class)->post($customer->id, 'opening', 9000);

        $this->assertTrue(app(Messenger::class)->automatic());
        $this->artisan('messaging:remind-debts', ['--force' => true])->assertSuccessful();

        Http::assertSent(fn ($r) => $r->url() === 'https://sms.example.iq/api/send' && $r->hasHeader('Authorization', 'Bearer k1')
            && $r['phone'] === '+9647701111111' && $r['sender'] === 'NUQTA' && str_contains($r['text'], 'سعد "أبو علي"'));
        $this->assertSame(['sms', 'sent'], [DB::table('messages')->value('channel'), DB::table('messages')->value('status')]);
    }

    public function test_sms_is_the_fallback_when_whatsapp_fails_and_twilio_works_too(): void
    {
        MessagingSettings::save(['driver' => 'cloud', 'cloud_token' => 'tok', 'cloud_phone_id' => '123456']);
        SmsSettings::save(['sms_mode' => 'fallback', 'sms_driver' => 'twilio', 'sms_account' => 'AC1', 'sms_secret' => 'tw', 'sms_from' => '+15550001']);
        Http::fake([
            'graph.facebook.com/*' => Http::response(['error' => ['message' => 'Not on WhatsApp']], 400),
            'api.twilio.com/*' => Http::response(['sid' => 'SM1'], 201),
        ]);

        $result = app(Messenger::class)->send('07709999999', 'مرحبا', 'test');

        $this->assertSame(['ok' => true, 'channel' => 'sms'], ['ok' => $result['ok'], 'channel' => $result['channel']]);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'Accounts/AC1/Messages.json') && $r['To'] === '+9647709999999' && $r['Body'] === 'مرحبا' && $r->hasHeader('Authorization', 'Basic '.base64_encode('AC1:tw')));
        $this->assertSame(['cloud:failed', 'sms:sent'], DB::table('messages')->orderBy('id')->get()->map(fn ($m) => $m->channel.':'.$m->status)->all());
    }

    public function test_the_settings_page_saves_sms_and_keeps_the_key_secret(): void
    {
        $manager = User::factory()->role('manager')->create();
        $this->actingAs($manager)->put(route('admin.messaging.settings.update'), [
            'driver' => 'link', 'receipt_text' => 'r', 'debt_text' => 'd', 'auto_remind' => false,
            'sms_mode' => 'always', 'sms_driver' => 'http', 'sms_url' => 'https://sms.example.iq/send', 'sms_method' => 'GET', 'sms_secret' => 'k',
        ])->assertSessionHasNoErrors();
        $this->assertTrue(SmsSettings::current()->always());
        $this->assertNotSame('k', DB::table('settings')->where('key', 'messaging.sms_secret')->value('value'));
        $props = $this->get(route('admin.messaging.settings'))->viewData('page')['props']['settings'];
        $this->assertTrue($props['has_sms_secret']);
        $this->assertArrayNotHasKey('sms_secret', $props);

        $this->put(route('admin.messaging.settings.update'), ['driver' => 'link', 'receipt_text' => 'r', 'debt_text' => 'd', 'sms_mode' => 'always', 'sms_driver' => 'http', 'sms_url' => ''])
            ->assertSessionHasErrors('sms_url');
    }
}
