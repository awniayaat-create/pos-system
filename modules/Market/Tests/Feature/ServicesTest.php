<?php

namespace Modules\Market\Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Catalog\Models\Category;
use Modules\Channels\Contracts\ChannelOrders;
use Modules\Market\Models\Account;
use Modules\Market\Models\Application;
use Modules\Market\Models\Coupon;
use Modules\Market\Models\Point;
use Modules\Market\Models\Prize;
use Modules\Market\Models\Spin;
use Modules\Market\Models\Store;
use Modules\Market\Models\Worker;
use Tests\Support\PosFixtures;
use Tests\TestCase;

/** The app's services: points, the wheel of luck, job seekers, joining. */
class ServicesTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    /** @return array{0: Account, 1: array<string, string>} */
    private function customer(string $phone = '07701234567'): array
    {
        $res = $this->postJson(route('api.v1.market.auth.register'), ['name' => 'Sara', 'phone' => $phone, 'password' => 'secret1'])->assertCreated();

        return [Account::findOrFail($res->json('account.id')), ['Authorization' => 'Bearer '.$res->json('token')]];
    }

    public function test_a_delivered_order_earns_points_once_and_enough_points_buy_a_free_delivery(): void
    {
        $category = Category::create(['name' => 'Burgers', 'pos_visible' => true]);
        $store = Store::create(['name' => 'Qalaa Burger', 'category_ids' => [$category->id], 'delivery_fee' => 1000]);
        $dish = $this->product(6000, ['category_id' => $category->id]);
        [$account, $auth] = $this->customer();
        $address = $this->postJson(route('api.v1.market.addresses.store'), ['label' => 'Home', 'area' => 'Wasiti', 'details' => 'Street 5'], $auth)->json('id');
        $order = fn (array $more, int $status = 201) => $this->postJson(route('api.v1.market.orders.store', $store), $more + ['key' => 'key-'.bin2hex(random_bytes(6)), 'address_id' => $address, 'lines' => [['product_id' => $dish->id, 'quantity' => 1]], 'total' => 7000], $auth)->assertStatus($status);
        Setting::put('market.points_goal', 20);

        $orders = app(ChannelOrders::class);
        foreach ([1, 2] as $turn) {
            $uuid = $order([])->json('order.uuid');
            $this->assertSame(($turn - 1) * 10, $account->balance()); // only once it is there
            $orders->acceptOrder($uuid);
            $orders->markReady($uuid);
            $orders->dispatch($uuid, 'Ali');
            $orders->delivered($uuid);
            $orders->delivered($uuid);
            $this->assertSame($turn * 10, $account->balance());
            if ($turn === 1) {
                $this->postJson(route('api.v1.market.points.redeem'), [], $auth)->assertStatus(422)->assertJsonPath('reason', 'points');
            }
        }

        $this->getJson(route('api.v1.market.points'), $auth)->assertOk()->assertJsonPath('balance', 20)->assertJsonPath('goal', 20)->assertJsonCount(2, 'history');
        $code = $this->postJson(route('api.v1.market.points.redeem'), [], $auth)->assertCreated()->assertJsonPath('balance', 0)->json('code.code');
        $this->postJson(route('api.v1.market.points.redeem'), [], $auth)->assertStatus(422);
        $this->getJson(route('api.v1.market.me'), $auth)->assertJsonPath('codes.0.code', $code);

        // The code is this customer's alone, and works once; a cancelled order gives it back.
        [, $stranger] = $this->customer('07709999999');
        $quote = ['lines' => [['product_id' => $dish->id, 'quantity' => 1]], 'code' => $code];
        $this->assertNotNull($this->postJson(route('api.v1.market.quote', $store), $quote, $stranger)->assertOk()->json('quote.coupon_error'));
        $this->assertNotNull($this->postJson(route('api.v1.market.quote', $store), $quote)->assertOk()->json('quote.coupon_error'));
        $this->postJson(route('api.v1.market.quote', $store), $quote, $auth)->assertJsonPath('quote.delivery_fee', 0);
        $uuid = $order(['code' => $code, 'total' => 6000])->json('order.uuid');
        $this->getJson(route('api.v1.market.me'), $auth)->assertJsonPath('codes', []);
        $order(['code' => $code, 'total' => 6000], 422);
        $this->postJson(route('api.v1.market.orders.cancel', $uuid), [], $auth)->assertOk();
        $this->getJson(route('api.v1.market.me'), $auth)->assertJsonPath('codes.0.code', $code);
    }

    public function test_the_wheel_turns_once_a_day_and_gives_what_the_server_drew(): void
    {
        $this->getJson(route('api.v1.market.home'))->assertJsonPath('config.services', ['jobs' => true, 'join' => true, 'wheel' => true, 'points' => true, 'invite' => true, 'repeat' => true]);
        $this->getJson(route('api.v1.market.wheel'))->assertOk()->assertJsonCount(8, 'prizes')->assertJsonPath('today', null)->assertJsonMissingPath('prizes.0.weight');
        $this->postJson(route('api.v1.market.wheel.spin'))->assertUnauthorized();

        $this->travelTo(now((string) config('pos.timezone'))->setTime(12, 0));
        [$account, $auth] = $this->customer();
        Prize::query()->update(['is_active' => false]);
        Prize::insert(array_map(fn ($i) => ['label' => 'Free', 'kind' => 'code', 'fee' => 0, 'min_order' => 5000, 'weight' => 1, 'sort' => $i, 'is_active' => true], [1, 2]));
        $spin = $this->postJson(route('api.v1.market.wheel.spin'), [], $auth)->assertOk()->assertJsonPath('spin.kind', 'code')->assertJsonCount(1, 'codes')->json('spin');
        $this->assertSame($account->id, Coupon::where('code', $spin['code']['code'])->sole()->account_id);
        $this->postJson(route('api.v1.market.wheel.spin'), [], $auth)->assertOk()->assertJsonPath('spin.code.code', $spin['code']['code']); // the same turn
        $this->assertSame(1, Spin::count());

        // A new account on the same number the same day has had its turn.
        $this->deleteJson(route('api.v1.market.me.destroy'), ['password' => 'secret1'], $auth)->assertOk();
        [$account, $auth] = $this->customer();
        $this->postJson(route('api.v1.market.wheel.spin'), [], $auth)->assertOk();
        $this->assertSame(1, Spin::count());

        $this->travel(1)->days();
        Prize::query()->update(['kind' => 'points', 'points' => 15]);
        $this->postJson(route('api.v1.market.wheel.spin'), [], $auth)->assertOk()->assertJsonPath('spin.points', 15);
        $this->assertSame(15, $account->balance());

        $this->travel(1)->days();
        Prize::query()->update(['is_active' => false]);
        $this->getJson(route('api.v1.market.home'))->assertJsonPath('config.services.wheel', false);
        $this->postJson(route('api.v1.market.wheel.spin'), [], $auth)->assertStatus(422);
        $this->assertSame(1, Point::count());
    }

    public function test_job_seekers_show_once_approved_and_their_number_needs_an_account(): void
    {
        [, $auth] = $this->customer();
        $body = ['name' => 'Ali Hassan', 'phone' => '07701234567', 'trade' => 'electrician', 'city' => 'Kirkuk', 'age' => 30, 'experience' => 8, 'about' => 'Houses and shops'];
        $this->putJson(route('api.v1.market.worker.save'), ['age' => 17, 'experience' => 1] + $body, $auth)->assertJsonValidationErrors('age');
        $this->putJson(route('api.v1.market.worker.save'), $body, $auth)->assertOk()->assertJsonPath('worker.state', 'pending');
        $this->getJson(route('api.v1.market.workers.index'))->assertOk()->assertJsonPath('workers', []);
        $worker = Worker::sole();
        [, $boss] = $this->customer('07708888888');
        $this->postJson(route('api.v1.market.workers.contact', $worker), [], $boss)->assertNotFound();

        $manager = User::factory()->role('manager')->create();
        $this->actingAs($manager)->get(route('admin.market.services'))->assertOk()->assertInertia(fn ($p) => $p->component('Market::Services', false)->where('workers.0.phone', '07701234567')->has('prizes', 8));
        $this->post(route('admin.market.workers.move', $worker), ['state' => 'approved'])->assertSessionHasNoErrors();

        $shown = $this->getJson(route('api.v1.market.workers.index', ['q' => 'kirk', 'trade' => 'electrician']))->assertJsonPath('workers.0.name', 'Ali Hassan')->assertJsonPath('offered', ['electrician']);
        $this->assertArrayNotHasKey('phone', $shown->json('workers.0'));
        $this->getJson(route('api.v1.market.workers.index', ['q' => '%']))->assertJsonPath('workers', []);
        $this->postJson(route('api.v1.market.workers.contact', $worker))->assertUnauthorized();
        $this->postJson(route('api.v1.market.workers.contact', $worker), [], $boss)->assertOk()->assertJsonPath('phone', '07701234567');
        $this->postJson(route('api.v1.market.workers.report', $worker), [], $boss)->assertOk();
        $this->postJson(route('api.v1.market.workers.report', $worker), [], $boss)->assertOk();
        $this->assertSame(1, $worker->reports()->count());

        // A change is looked at again.
        $this->putJson(route('api.v1.market.worker.save'), ['name' => 'Someone else'] + $body, $auth)->assertJsonPath('worker.state', 'pending');
        $this->getJson(route('api.v1.market.workers.index'))->assertJsonPath('workers', []);
        $this->deleteJson(route('api.v1.market.worker.destroy'), [], $auth)->assertOk();
        $this->assertSame(0, Worker::count());
    }

    public function test_drivers_and_shops_ask_to_join_and_the_manager_answers(): void
    {
        [, $auth] = $this->customer();
        $driver = ['kind' => 'driver', 'name' => 'Omar', 'phone' => '07701234567', 'city' => 'Kirkuk', 'age' => 25, 'vehicle' => 'motorcycle', 'experienced' => true];
        $this->postJson(route('api.v1.market.applications.store'), array_diff_key($driver, ['vehicle' => 1]), $auth)->assertJsonValidationErrors('vehicle');
        $this->postJson(route('api.v1.market.applications.store'), $driver, $auth)->assertCreated()->assertJsonPath('application.state', 'new');
        $this->postJson(route('api.v1.market.applications.store'), ['vehicle' => 'car'] + $driver, $auth)->assertOk(); // still waiting: corrected, not doubled
        $this->assertSame('car', Application::sole()->vehicle);
        $this->postJson(route('api.v1.market.applications.store'), ['kind' => 'store', 'name' => 'Omar', 'phone' => '07701234567', 'city' => 'Kirkuk', 'business' => 'Omar Grill', 'business_kind' => 'restaurant'], $auth)->assertCreated();

        $manager = User::factory()->role('manager')->create();
        $this->actingAs($manager)->get(route('admin.market.index'))->assertInertia(fn ($p) => $p->where('waiting', 2));
        $this->post(route('admin.market.applications.move', Application::first()), ['state' => 'contacted'])->assertSessionHasNoErrors();
        $this->postJson(route('admin.market.applications.accept', Application::first()))->assertOk();
        $this->getJson(route('api.v1.market.applications.index'), $auth)->assertJsonCount(2, 'applications')->assertJsonPath('applications.1.state', 'accepted');

        $this->post(route('admin.market.prizes.save'), ['label' => 'Half price', 'kind' => 'code', 'fee' => 500, 'min_order' => 0, 'points' => 0, 'weight' => 3, 'sort' => 9, 'is_active' => true])->assertSessionHasNoErrors();
        $this->post(route('admin.market.prizes.save'), ['label' => 'None', 'kind' => 'points', 'fee' => 0, 'min_order' => 0, 'points' => 0, 'weight' => 3, 'sort' => 9])->assertSessionHasErrors('points');
        $this->delete(route('admin.market.prizes.destroy', Prize::where('label', 'Half price')->sole()))->assertSessionHasNoErrors();
        $this->actingAs(User::factory()->role('cashier')->create())->get(route('admin.market.services'))->assertForbidden();

        Setting::put('market.join', false);
        $this->postJson(route('api.v1.market.applications.store'), $driver, $auth)->assertStatus(409);
    }
}
