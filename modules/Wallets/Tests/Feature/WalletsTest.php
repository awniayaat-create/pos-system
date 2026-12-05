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
        config(['services.zaincash' => ['msisdn' => '9647835077893', 'merchant_id' => 'm-1', 'secret' => 'shh', 'service_type' => 'POS', 'live' => false]]);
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

        $start = $this->actingAs($cashier)->postJson(route('pos.wallets.zaincash.start'), ['amount' => 25000, 'order_uid' => $uid])->assertOk()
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

        $this->get(route('wallets.zaincash.return', ['token' => Jwt::encode(['id' => 'zc-9', 'status' => 'success'], 'wrong')]))->assertOk();
        $this->assertSame('pending', DB::table('wallet_payments')->where('id', $id)->value('status'));
        $this->get(route('wallets.zaincash.return', ['token' => Jwt::encode(['id' => 'zc-9', 'status' => 'success', 'exp' => time() + 60], 'shh')]))->assertOk();
        $this->assertSame('paid', DB::table('wallet_payments')->where('id', $id)->value('status'));

        config(['services.zaincash.secret' => null]);
        $this->actingAs(User::factory()->role('cashier')->create())->postJson(route('pos.wallets.zaincash.start'), ['amount' => 1000, 'order_uid' => (string) Str::uuid()])->assertStatus(422);
        $this->assertSame(['qicard', 'zaincash'], DB::table('payment_methods')->where('type', 'transfer')->orderBy('sort')->pluck('wallet')->all());
    }
}
