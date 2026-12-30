<?php

namespace Modules\Market\Tests\Feature;

use App\Models\RolePermission;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Catalog\Models\Category;
use Modules\Channels\Contracts\ChannelOrders;
use Modules\Channels\Models\ChannelOrder;
use Modules\Market\Models\Account;
use Modules\Market\Models\Coupon;
use Modules\Market\Models\Invite;
use Modules\Market\Models\MarketOrder;
use Modules\Market\Models\Notice;
use Modules\Market\Models\Problem;
use Modules\Market\Models\Repeat;
use Modules\Market\Models\Store;
use Modules\Orders\Models\Order;
use Tests\Support\PosFixtures;
use Tests\TestCase;

/** Money off the food, problems, notices, inviting friends, weekly orders and address names. */
class CareTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    private Store $store;

    private $burger;

    private $cola;

    protected function setUp(): void
    {
        parent::setUp();
        $menu = Category::create(['name' => 'Burgers', 'pos_visible' => true]);
        $this->store = Store::create(['name' => 'Qalaa Burger', 'category_ids' => [$menu->id], 'delivery_fee' => 1000, 'prep_min' => 20, 'prep_max' => 30]);
        $this->burger = $this->product(6000, ['name' => 'Burger', 'category_id' => $menu->id]);
        $this->cola = $this->product(1000, ['name' => 'Cola', 'category_id' => $menu->id]);
    }

    /** @return array{0: Account, 1: array<string, string>, 2: int} */
    private function customer(string $phone = '07701234567', array $more = []): array
    {
        $res = $this->postJson(route('api.v1.market.auth.register'), $more + ['name' => 'Sara', 'phone' => $phone, 'password' => 'secret1'])->assertCreated();
        $auth = ['Authorization' => 'Bearer '.$res->json('token')];
        $address = $this->postJson(route('api.v1.market.addresses.store'), ['label' => 'Home', 'area' => 'Wasiti', 'details' => 'Street 5'], $auth)->assertCreated()->json('id');

        return [Account::findOrFail($res->json('account.id')), $auth, $address];
    }

    private function order(array $auth, int $address, int $total, array $more = [])
    {
        return $this->postJson(route('api.v1.market.orders.store', $this->store), $more + [
            'key' => 'key-'.bin2hex(random_bytes(6)), 'address_id' => $address, 'total' => $total,
            'lines' => [['product_id' => $this->burger->id, 'quantity' => 2], ['product_id' => $this->cola->id, 'quantity' => 1]],
        ], $auth);
    }

    private function deliver(string $uuid): void
    {
        $orders = app(ChannelOrders::class);
        $orders->acceptOrder($uuid);
        $orders->markReady($uuid);
        $orders->dispatch($uuid, 'Ali');
        $orders->delivered($uuid);
    }

    public function test_an_offer_takes_money_off_the_food_down_to_the_register_and_a_refund(): void
    {
        Setting::put('pricing.cash_rounding', 250);
        RolePermission::updateOrCreate(['role' => 'cashier', 'permission' => 'pos.discount'], ['allowed' => false]); // the promise is enough
        $this->store->update(['offer_percent' => 20, 'offer_max' => 2500]);
        [, $auth, $address] = $this->customer();
        $this->getJson(route('api.v1.market.home'))->assertJsonPath('stores.0.offer.percent', 20);

        // 13,000 of food: 20% is 2,600, but the offer stops at 2,500.
        $uuid = $this->order($auth, $address, 11500)->assertCreated()
            ->assertJsonPath('order.subtotal', 13000)->assertJsonPath('order.discount', 2500)->assertJsonPath('order.total', 11500)->json('order.uuid');
        $lines = ChannelOrder::sole()->lines;
        $this->assertSame([2308, 192], [$lines[0]['discount_amount'], $lines[1]['discount_amount']]);

        $cashier = User::factory()->role('cashier')->create();
        $session = $this->openSession($cashier);
        $fee = (int) DB::table('products')->where('sku', 'DELIVERY')->value('id');
        $payload = fn (string $id, int $off, int $total) => $this->orderPayload($session, [
            ['product_id' => $this->burger->id, 'quantity' => '2', 'unit_price' => 6000, 'discount_amount' => $off],
            ['product_id' => $this->cola->id, 'quantity' => '1', 'unit_price' => 1000, 'discount_amount' => 192],
            ['product_id' => $fee, 'quantity' => '1', 'unit_price' => 1000],
        ], [['method_id' => $this->cashId(), 'amount' => $total]], ['client_uuid' => $id, 'channel' => 'qalaa', 'total' => $total]);
        $this->actingAs($cashier)->postJson(route('pos.orders.sync'), ['orders' => [$payload($uuid, 2308, 11500)]])->assertOk();
        $paid = Order::where('client_uuid', $uuid)->sole();
        $this->assertSame([11500, 2500], [(int) $paid->total, (int) $paid->discount_total]);
        $this->assertEmpty($paid->flags);

        // A register that takes more off than was promised is noticed.
        $other = $this->order($auth, $address, 11500)->json('order.uuid');
        $this->actingAs($cashier)->postJson(route('pos.orders.sync'), ['orders' => [$payload($other, 5308, 8500)]])->assertOk();
        $this->assertSame('discount_not_allowed', Order::where('client_uuid', $other)->sole()->flags[0]['type'] ?? null);
    }

    public function test_the_better_of_a_code_and_the_offer_counts_and_codes_off_the_food_work_on_pickup(): void
    {
        [, $auth] = $this->customer();
        $quote = fn (string $code, bool $pickup = false) => $this->postJson(route('api.v1.market.quote', $this->store), ['lines' => [['product_id' => $this->burger->id, 'quantity' => 2]], 'code' => $code, 'pickup' => $pickup], $auth)->assertOk()->json('quote');
        $this->actingAs(User::factory()->role('owner')->create());
        $code = fn (array $x) => $this->post(route('admin.market.coupons.save'), $x + ['title' => 'Off', 'gives' => 'food', 'fee' => 0, 'min_order' => 0, 'per_account' => 1]);
        $code(['code' => 'NOTHING'])->assertSessionHasErrors('amount');
        $code(['code' => 'TEN', 'percent' => 10])->assertSessionHasNoErrors();
        $code(['code' => 'THREE', 'amount' => 3000])->assertSessionHasNoErrors();
        $code(['code' => 'FREE', 'gives' => 'delivery'])->assertSessionHasNoErrors();

        $this->assertSame([1200, 11800], [$quote('ten')['discount'], $quote('ten')['total']]);
        $this->assertSame([3000, 9000, null], [$quote('THREE', true)['discount'], $quote('THREE', true)['total'], $quote('THREE', true)['coupon_error']]);
        $this->store->update(['offer_percent' => 20]);
        $this->assertSame([2400, null], [$quote('TEN')['discount'], $quote('TEN')['coupon']]);
        $this->assertNotNull($quote('TEN')['coupon_error']);
        $this->assertSame([3000, 10000], [$quote('THREE')['discount'], $quote('THREE')['total']]);
        $this->assertSame([2400, 0], [$quote('FREE')['discount'], $quote('FREE')['delivery_fee']]); // the delivery is another matter
        $this->store->update(['offer_ends_on' => now()->subDays(2)->toDateString()]);
        $this->assertSame(0, $quote('')['discount']);
    }

    public function test_a_problem_reaches_the_manager_with_its_photo_and_the_answer_comes_back_with_a_code(): void
    {
        Storage::fake('local');
        [$account, $auth, $address] = $this->customer();
        $uuid = $this->order($auth, $address, 14000)->json('order.uuid');
        [, $stranger] = $this->customer('07709999999');
        $this->postJson(route('api.v1.market.orders.problem', $uuid), ['kind' => 'missing'], $stranger)->assertNotFound();
        $this->postJson(route('api.v1.market.orders.problem', $uuid), ['kind' => 'other'], $auth)->assertStatus(422);
        $this->post(route('api.v1.market.orders.problem', $uuid), ['kind' => 'missing', 'photo' => UploadedFile::fake()->create('x.html', 5, 'text/html')], $auth + ['Accept' => 'application/json'])->assertStatus(422);
        $this->post(route('api.v1.market.orders.problem', $uuid), ['kind' => 'missing', 'note' => 'No cola', 'photo' => UploadedFile::fake()->image('bag.jpg')], $auth + ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('order.problem.state', 'new')->assertJsonPath('order.problem.photo', true);
        $problem = Problem::sole();
        Storage::disk('local')->assertExists($problem->photo_path);

        $this->get(route('admin.market.problems.photo', $problem))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->role('cashier')->create())->get(route('admin.market.problems.photo', $problem))->assertForbidden();
        $this->actingAs(User::factory()->role('owner')->create());
        $this->get(route('admin.market.problems.photo', $problem))->assertOk()->assertHeader('content-type', 'image/jpeg');
        $this->get(route('admin.market.services'))->assertInertia(fn ($page) => $page->where('problems.0.note', 'No cola')->where('problems.0.store', 'Qalaa Burger')->where('problems.0.phone', '07701234567'));
        $this->getJson(route('manager.data'))->assertOk()->assertJsonFragment(['key' => 'market_problems']);
        $this->post(route('admin.market.problems.answer', $problem), ['state' => 'solved'])->assertSessionHasErrors('answer');
        $this->post(route('admin.market.problems.answer', $problem), ['state' => 'solved', 'answer' => 'Sorry!', 'amount' => 1000])->assertSessionHasNoErrors();
        $this->post(route('admin.market.problems.answer', $problem), ['state' => 'solved', 'answer' => 'Sorry!', 'amount' => 1000]); // twice: one code
        $coupon = Coupon::where('account_id', $account->id)->sole();
        $this->assertSame(['food', 1000], [$coupon->gives, $coupon->amount]);

        $this->getJson(route('api.v1.market.orders.show', $uuid), $auth)->assertJsonPath('order.problem.answer', 'Sorry!')->assertJsonPath('order.problem.code', $coupon->code);
        $this->postJson(route('api.v1.market.orders.problem', $uuid), ['kind' => 'late'], $auth)->assertStatus(409);
        $path = $problem->photo_path;
        $this->deleteJson(route('api.v1.market.me.destroy'), ['password' => 'secret1'], $auth)->assertOk();
        Storage::disk('local')->assertMissing($path);
    }

    public function test_each_step_of_an_order_is_told_once_and_marked_read(): void
    {
        [$account, $auth, $address] = $this->customer();
        $uuid = $this->order($auth, $address, 14000)->json('order.uuid');
        $this->deliver($uuid);
        app(ChannelOrders::class)->delivered($uuid);
        $list = $this->getJson(route('api.v1.market.notices.index'), $auth)->assertOk()->assertJsonPath('unread', 3)->json('notices');
        $this->assertSame(['delivered', 'out', 'accepted'], array_column($list, 'kind'));
        $this->postJson(route('api.v1.market.notices.read'), ['up_to' => $list[1]['id']], $auth)->assertJsonPath('unread', 1);

        // Their own cancelling is no news; the restaurant's is, with its reason.
        $mine = $this->order($auth, $address, 14000)->json('order.uuid');
        $this->postJson(route('api.v1.market.orders.cancel', $mine), [], $auth)->assertOk();
        $theirs = $this->order($auth, $address, 14000)->json('order.uuid');
        app(ChannelOrders::class)->cancelOrder($theirs, 'No bread');
        $this->assertSame([$theirs], Notice::where('account_id', $account->id)->where('kind', 'cancelled')->pluck('order_uuid')->all());
        $this->assertSame('No bread', Notice::where('kind', 'cancelled')->sole()->body);
    }

    public function test_a_friend_gets_a_gift_at_once_and_the_inviter_after_the_first_order(): void
    {
        [$inviter, $auth] = $this->customer();
        $code = $this->getJson(route('api.v1.market.invite'), $auth)->assertOk()->assertJsonPath('amount', 2000)->json('code');
        $this->postJson(route('api.v1.market.auth.register'), ['name' => 'Omar', 'phone' => '07701111111', 'password' => 'secret1', 'invite' => 'NOPE'])->assertJsonValidationErrors(['invite']);
        [$friend, $friendAuth, $address] = $this->customer('07702222222', ['invite' => strtolower($code)]);
        $gift = $this->getJson(route('api.v1.market.me'), $friendAuth)->assertJsonCount(1, 'codes')->json('codes.0.code');
        $this->assertSame([], $inviter->codes());

        $uuid = $this->order($friendAuth, $address, 12000, ['code' => $gift])->assertCreated()->json('order.uuid');
        $this->assertSame([], $inviter->codes());
        $this->deliver($uuid);
        $this->assertCount(1, $inviter->codes());
        $this->deliver($this->order($friendAuth, $address, 14000)->json('order.uuid'));
        $this->assertCount(1, $inviter->codes()); // once
        $this->assertSame(1, Notice::where('account_id', $inviter->id)->where('kind', 'invite')->count());

        // The same number again gives nothing.
        $this->deleteJson(route('api.v1.market.me.destroy'), ['password' => 'secret1'], $friendAuth)->assertOk();
        [$again] = $this->customer('07702222222', ['invite' => $code]);
        $this->assertSame([], $again->codes());
        $this->assertSame(1, Invite::count());
    }

    public function test_a_weekly_order_comes_on_its_days_and_asks_before_a_higher_price(): void
    {
        Setting::put('pos.timezone', 'Asia/Baghdad');
        $this->travelTo(now('Asia/Baghdad')->next(4)->setTime(9, 0)); // a Thursday morning
        [$account, $auth, $address] = $this->customer();
        $uuid = $this->order($auth, $address, 14000)->json('order.uuid');
        $this->postJson(route('api.v1.market.repeats.quote', $uuid), ['address_id' => $address], $auth)->assertOk()->assertJsonPath('quote.total', 14000);
        $body = ['address_id' => $address, 'days' => [4], 'time' => '13:00', 'total' => 14000];
        $this->postJson(route('api.v1.market.repeats.store', $uuid), ['total' => 1] + $body, $auth)->assertStatus(409);
        $id = $this->postJson(route('api.v1.market.repeats.store', $uuid), $body, $auth)->assertCreated()->assertJsonPath('repeats.0.summary', '2 × Burger، Cola')->json('id');

        $this->artisan('market:repeats');
        $this->assertSame(1, MarketOrder::count()); // too early
        $this->travelTo(now('Asia/Baghdad')->setTime(12, 1));
        $this->artisan('market:repeats');
        $this->artisan('market:repeats');
        $this->assertSame(2, MarketOrder::count());
        $made = ChannelOrder::latest('id')->first();
        $this->assertSame([14000, '13:00'], [$made->total, $made->due_at->timezone('Asia/Baghdad')->format('H:i')]);
        $this->assertSame(7, (int) round(now()->startOfDay()->diffInDays(Repeat::sole()->next_at->startOfDay())));
        $this->assertSame(1, Notice::where('account_id', $account->id)->where('kind', 'repeat')->count());

        // Dearer the week after: it waits for a yes.
        $this->burger->update(['price' => 7000]);
        $this->travelTo(now('Asia/Baghdad')->addDays(7));
        $this->artisan('market:repeats');
        $this->assertSame(2, MarketOrder::count());
        $this->getJson(route('api.v1.market.repeats.index'), $auth)->assertJsonPath('repeats.0.total', 14000)->assertJsonPath('repeats.0.is_active', true);
        $this->assertNotNull(Repeat::sole()->problem);
        $this->putJson(route('api.v1.market.repeats.update', $id), ['total' => 16000], $auth)->assertOk()->assertJsonPath('repeats.0.problem', null);
        $this->travelTo(now('Asia/Baghdad')->addDays(7));
        $this->artisan('market:repeats');
        $this->assertSame(3, MarketOrder::count());

        $this->putJson(route('api.v1.market.repeats.update', $id), ['is_active' => false], $auth)->assertJsonPath('repeats.0.next_at', null);
        $this->travelTo(now('Asia/Baghdad')->addDays(7));
        $this->artisan('market:repeats');
        $this->assertSame(3, MarketOrder::count());
        $this->store->update(['hours' => array_fill(0, 7, ['10:00', '22:00'])]);
        $this->putJson(route('api.v1.market.repeats.update', $id), ['time' => '23:30'], $auth)->assertStatus(422)->assertJsonPath('reason', 'closed');
        $this->deleteJson(route('api.v1.market.repeats.destroy', $id), [], $auth)->assertJsonPath('repeats', []);
    }

    public function test_two_addresses_never_share_a_name(): void
    {
        [, $auth, $address] = $this->customer();
        $add = fn () => $this->postJson(route('api.v1.market.addresses.store'), ['label' => 'Home', 'details' => 'Street 6'], $auth)->assertCreated();
        $add();
        $this->assertEqualsCanonicalizing(['Home', 'Home 2', 'Home 3'], array_column($add()->json('addresses'), 'label'));
        $this->putJson(route('api.v1.market.addresses.update', $address), ['label' => 'Home', 'details' => 'Street 7'], $auth)->assertOk(); // its own name stays
        $this->assertSame('Home', Account::sole()->addresses()->find($address)->label);
    }
}
