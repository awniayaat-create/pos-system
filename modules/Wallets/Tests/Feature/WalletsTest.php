<?php

namespace Modules\Wallets\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\Wallets\Services\Jwt;
use Tests\Support\PosFixtures;
use Tests\TestCase;

class WalletsTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    private function configure(): void
    {
        config(['services.zaincash' => ['msisdn' => '9647835077893', 'merchant_id' => 'm-1', 'secret' => 'shh', 'service_type' => 'POS', 'live' => false, 'client_id' => null]]);
    }

    public function test_the_till_asks_zaincash_and_learns_when_the_customer_paid(): void
    {
        $this->configure();
        $statuses = ['pending', 'success'];
        Http::fake([
            'test.zaincash.iq/transaction/init' => Http::response(['id' => 'zc-77']),
            'test.zaincash.iq/transaction/get' => function () use (&$statuses) {
                return Http::response(['status' => array_shift($statuses)]);
            },
        ]);
        $cashier = User::factory()->role('cashier')->create();
        $uid = (string) Str::uuid();

        $start = $this->actingAs($cashier)->postJson(route('pos.wallets.start', 'zaincash'), ['amount' => 25000, 'order_uid' => $uid])->assertOk()
            ->assertJsonPath('transaction', 'zc-77')->assertJsonPath('url', 'https://test.zaincash.iq/transaction/pay?id=zc-77');
        Http::assertSent(function (Request $r) {
            if (! str_ends_with($r->url(), '/transaction/init')) {
                return false;
            }
            $payload = Jwt::decode($r['token'], 'shh');

            return $r['merchantId'] === 'm-1' && $payload['amount'] === 25000 && $payload['msisdn'] === 9647835077893 && str_starts_with($payload['orderId'], 'POS-');
        });

        $this->getJson(route('pos.wallets.status', $start['id']))->assertJsonPath('status', 'pending');
        $this->getJson(route('pos.wallets.status', $start['id']))->assertJsonPath('status', 'paid')->assertJsonPath('transaction', 'zc-77');
        $this->getJson(route('pos.wallets.status', $start['id']))->assertJsonPath('status', 'paid'); // no more calls
        Http::assertSentCount(3);

        $other = User::factory()->role('cashier')->create();
        $this->actingAs($other)->getJson(route('pos.wallets.status', $start['id']))->assertForbidden();
    }

    public function test_the_redirect_token_must_be_signed_and_a_server_without_zaincash_refuses(): void
    {
        $this->configure();
        $id = DB::table('wallet_payments')->insertGetId(['provider' => 'zaincash', 'external_id' => 'zc-9', 'order_uid' => (string) Str::uuid(), 'amount' => 1000, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);

        $this->get(route('wallets.return', ['zaincash', 'token' => Jwt::encode(['id' => 'zc-9', 'status' => 'success'], 'wrong')]))->assertOk();
        $this->assertSame('pending', DB::table('wallet_payments')->where('id', $id)->value('status'));
        $this->get(route('wallets.return', ['zaincash', 'token' => Jwt::encode(['id' => 'zc-9', 'status' => 'success', 'exp' => time() + 60], 'shh')]))->assertOk();
        $this->assertSame('paid', DB::table('wallet_payments')->where('id', $id)->value('status'));

        config(['services.zaincash.secret' => null]);
        $this->actingAs(User::factory()->role('cashier')->create())->postJson(route('pos.wallets.start', 'zaincash'), ['amount' => 1000, 'order_uid' => (string) Str::uuid()])->assertStatus(422);
        $this->assertSame(['qicard', 'zaincash'], DB::table('payment_methods')->where('type', 'transfer')->orderBy('sort')->pluck('wallet')->all());
    }

    public function test_zaincash_v2_takes_a_token_starts_a_transaction_and_reads_its_status(): void
    {
        config(['services.zaincash' => ['client_id' => 'cid', 'client_secret' => 'csec', 'api_key' => 'key', 'base_url' => null, 'service_type' => 'POS']]);
        $statuses = ['PENDING', 'SUCCESS'];
        Http::fake([
            'pg-api-uat.zaincash.iq/oauth2/token' => Http::response(['access_token' => 'tok', 'expires_in' => 3600]),
            'pg-api-uat.zaincash.iq/api/v2/payment-gateway/transaction/init' => Http::response(['transactionDetails' => ['transactionId' => 'tx-5'], 'redirectUrl' => 'https://pg-api-uat.zaincash.iq/transaction/pay?id=tx-5']),
            'pg-api-uat.zaincash.iq/api/v2/payment-gateway/transaction/inquiry/tx-5' => function () use (&$statuses) {
                return Http::response(['status' => array_shift($statuses)]);
            },
        ]);
        $cashier = User::factory()->role('cashier')->create();
        $this->actingAs($cashier);

        $start = $this->postJson(route('pos.wallets.start', 'zaincash'), ['amount' => 5000, 'order_uid' => (string) Str::uuid()])->assertOk()
            ->assertJsonPath('transaction', 'tx-5')->assertJsonPath('url', 'https://pg-api-uat.zaincash.iq/transaction/pay?id=tx-5');
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/oauth2/token') && $r['grant_type'] === 'client_credentials' && $r['client_id'] === 'cid' && $r['scope'] === 'payment:read payment:write');
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/transaction/init') && $r->hasHeader('Authorization', 'Bearer tok')
            && $r['amount'] === ['value' => 5000, 'currency' => 'IQD'] && str_starts_with($r['orderId'], 'POS-') && str_ends_with($r['redirectUrls']['successUrl'], '/wallets/zaincash/return'));

        $this->getJson(route('pos.wallets.status', $start['id']))->assertJsonPath('status', 'pending');
        $this->getJson(route('pos.wallets.status', $start['id']))->assertJsonPath('status', 'paid')->assertJsonPath('provider', 'zaincash');
        Http::assertSentCount(4); // the token is asked once

        // The way back: a JWT signed with the API key, data nested.
        $id = DB::table('wallet_payments')->insertGetId(['provider' => 'zaincash', 'external_id' => 'tx-6', 'order_uid' => (string) Str::uuid(), 'amount' => 1000, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        $this->get(route('wallets.return', ['zaincash', 'token' => Jwt::encode(['data' => ['transactionId' => 'tx-6', 'status' => 'SUCCESS']], 'csec')]))->assertOk();
        $this->assertSame('pending', DB::table('wallet_payments')->where('id', $id)->value('status'));
        $this->get(route('wallets.return', ['zaincash', 'token' => Jwt::encode(['data' => ['transactionId' => 'tx-6', 'status' => 'SUCCESS']], 'key')]))->assertOk();
        $this->assertSame('paid', DB::table('wallet_payments')->where('id', $id)->value('status'));
    }

    public function test_qi_card_starts_a_payment_with_basic_auth_and_the_terminal_and_the_till_learns_of_it(): void
    {
        config(['services.qicard' => ['username' => 'u', 'password' => 'p', 'terminal_id' => '42', 'base_url' => null, 'notification_url' => null]]);
        Http::fake([
            'uat-sandbox-3ds-api.qi.iq/api/v1/payment' => Http::response(['paymentId' => 'qi-1', 'formUrl' => 'https://uat-sandbox-3ds-api.qi.iq/payment-page?id=qi-1']),
            'uat-sandbox-3ds-api.qi.iq/api/v1/payment/qi-1/status' => Http::response(['status' => 'SUCCESS']),
        ]);
        $cashier = User::factory()->role('cashier')->create();
        $props = $this->actingAs($cashier)->get(route('pos.screen', $this->register()))->viewData('page')['props'];
        $this->assertTrue($props['wallets']['qicard']);

        $start = $this->postJson(route('pos.wallets.start', 'qicard'), ['amount' => 12000, 'order_uid' => (string) Str::uuid()])->assertOk()->assertJsonPath('transaction', 'qi-1');
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/payment') && $r->hasHeader('X-Terminal-Id', '42') && $r->hasHeader('Authorization', 'Basic '.base64_encode('u:p'))
            && $r['amount'] === 12000 && $r['currency'] === 'IQD' && str_ends_with($r['finishPaymentUrl'], '/wallets/qicard/return'));
        $this->getJson(route('pos.wallets.status', $start['id']))->assertJsonPath('status', 'paid')->assertJsonPath('provider', 'qicard');

        $this->postJson(route('pos.wallets.start', 'fastpay'), ['amount' => 1000, 'order_uid' => (string) Str::uuid()])->assertNotFound();
    }
}
