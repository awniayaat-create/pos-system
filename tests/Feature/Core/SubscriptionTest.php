<?php

namespace Tests\Feature\Core;

use App\Core\Menu\MenuRegistry;
use App\Core\Subscription\Subscription;
use App\Core\Subscription\SubscriptionCode;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Sessions\Actions\OpenSession;
use Tests\Support\PosFixtures;
use Tests\TestCase;

class SubscriptionTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    private array $keys;

    protected function setUp(): void
    {
        parent::setUp();
        $this->keys = SubscriptionCode::keyPair();
        config(['subscription.enabled' => true, 'subscription.public_key' => $this->keys['public'], 'subscription.private_key' => $this->keys['private'],
            'subscription.trial_days' => 14, 'subscription.grace_days' => 3, 'subscription.free.enabled' => false]);
    }

    private function code(string $until, ?int $registers = null, ?string $key = null): string
    {
        return SubscriptionCode::sign(['id' => 'S1', 'shop' => 'Al-Noor', 'plan' => 'basic', 'until' => $until, 'registers' => $registers], $key ?? $this->keys['private']);
    }

    public function test_a_new_copy_runs_a_trial_then_warns_then_stops_selling_but_keeps_syncing(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 1)->setTime(10, 0));
        $this->assertSame('trial', app(Subscription::class)->status()['state']);
        $this->assertSame('2026-12-14', app(Subscription::class)->status()['until']);

        $this->travelTo(now()->setDate(2026, 12, 16));
        $this->assertSame('grace', app(Subscription::class)->status()['state']);
        $cashier = User::factory()->role('cashier')->create();
        $this->actingAs($cashier)->get(route('dashboard'))->assertOk();

        $this->travelTo(now()->setDate(2026, 12, 19));
        $this->assertSame('expired', app(Subscription::class)->status()['state']);
        $this->get(route('dashboard'))->assertRedirect(route('subscription'));
        $this->postJson(route('pos.sessions.open', $this->register()), ['opening_cash' => 0])->assertStatus(402);
        // Sales already made still arrive.
        $this->assertNotSame(402, $this->postJson(route('pos.orders.sync'), ['orders' => []])->status());
        $this->get(route('subscription'))->assertOk();
    }

    public function test_the_owner_renews_with_a_signed_code_and_a_forged_one_is_refused(): void
    {
        $this->travelTo(now()->setDate(2027, 2, 1));
        Setting::put('subscription.trial_started', '2026-01-01');
        $owner = User::factory()->role('owner')->create();
        $this->actingAs($owner)->get(route('dashboard'))->assertRedirect(route('subscription'));

        $forged = $this->code('2030-01-01', null, SubscriptionCode::keyPair()['private']);
        $this->post(route('subscription.store'), ['code' => $forged])->assertSessionHasErrors('code');
        $tampered = preg_replace('/^NQ1\.[^.]+/', 'NQ1.'.rtrim(strtr(base64_encode(json_encode(['shop' => 'x', 'until' => '2099-01-01'])), '+/', '-_'), '='), $this->code('2027-03-01'));
        $this->post(route('subscription.store'), ['code' => $tampered])->assertSessionHasErrors('code');

        $this->post(route('subscription.store'), ['code' => $this->code('2027-03-01')])->assertRedirect(route('subscription'));
        $status = app(Subscription::class)->status();
        $this->assertSame(['active', 'Al-Noor', '2027-03-01', 28], [$status['state'], $status['shop'], $status['until'], $status['days_left']]);
        $this->get(route('dashboard'))->assertOk();
        $this->assertDatabaseHas('activity_logs', ['action' => 'subscription.renewed']);

        $cashier = User::factory()->role('cashier')->create();
        $this->actingAs($cashier)->post(route('subscription.store'), ['code' => $this->code('2028-01-01')])->assertForbidden();
    }

    public function test_the_plan_limits_open_registers_and_the_vendor_command_signs_codes(): void
    {
        Setting::put('subscription.code', $this->code(now()->addMonth()->toDateString(), 1));
        $this->openSession(config: $this->register('C01'));

        try {
            app(OpenSession::class)($this->register('C02'), User::factory()->role('cashier')->create(), 0);
            $this->fail('A second register opened on a one-register plan.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('1', $e->errors()['config'][0]);
        }

        Artisan::call('subscription:issue', ['shop' => 'Mansour shop', '--plan' => 'pro', '--until' => '2027-06-30']);
        $payload = SubscriptionCode::verify(trim(Artisan::output()), $this->keys['public']);
        $this->assertSame(['Mansour shop', 'pro', '2027-06-30', 3], [$payload['shop'], $payload['plan'], $payload['until'], $payload['registers']]);
        $this->assertTrue(Str::isUlid($payload['id']));
    }

    public function test_nothing_changes_while_subscriptions_are_off(): void
    {
        config(['subscription.enabled' => false]);
        Setting::put('subscription.trial_started', '2020-01-01');
        $this->actingAs(User::factory()->role('cashier')->create())->get(route('dashboard'))->assertOk();
        $this->get(route('subscription'))->assertNotFound();
        $this->assertSame('off', app(Subscription::class)->status()['state']);
    }

    public function test_the_free_plan_keeps_selling_and_locks_only_its_pages(): void
    {
        config(['subscription.free.enabled' => true]);
        $this->travelTo(now()->setDate(2026, 12, 1)->setTime(10, 0));
        $this->assertSame('trial', app(Subscription::class)->status()['state']);
        $owner = User::factory()->role('owner')->create();
        $this->actingAs($owner)->get(route('admin.bills.index'))->assertOk();

        $this->travelTo(now()->setDate(2026, 12, 15));
        $status = app(Subscription::class)->status();
        $this->assertSame(['free', 1, null], [$status['state'], $status['registers'], $status['until']]);
        $this->get(route('admin.bills.index'))->assertRedirect(route('subscription'));
        $this->get(route('admin.roles.index'))->assertRedirect(route('subscription'));
        $this->getJson(route('admin.bills.index'))->assertStatus(402)->assertJsonPath('subscription', 'free');
        $this->get(route('subscription'))->assertOk()->assertInertia(fn ($p) => $p->where('status.state', 'free'));
        $routes = array_column(app(MenuRegistry::class)->for($owner), 'route');
        $this->assertContains('admin.products.index', $routes);
        $this->assertNotContains('admin.bills.index', $routes);
        $this->assertNotContains('admin.roles.index', $routes);

        // One register sells, a second does not open.
        $this->actingAs(User::factory()->role('cashier')->create())->postJson(route('pos.sessions.open', $this->register('C01')), ['opening_cash' => 0])->assertSuccessful();
        $this->postJson(route('pos.sessions.open', $this->register('C02')), ['opening_cash' => 0])->assertStatus(422);

        // A code opens everything; when it ends there are grace days, then free again.
        Setting::put('subscription.code', $this->code('2026-12-31'));
        $this->actingAs($owner)->get(route('admin.bills.index'))->assertOk();
        $this->travelTo(now()->setDate(2027, 1, 2));
        $this->assertSame('grace', app(Subscription::class)->status()['state']);
        $this->travelTo(now()->setDate(2027, 1, 5));
        $this->assertSame(['free', 'Al-Noor'], [app(Subscription::class)->status()['state'], app(Subscription::class)->status()['shop']]);
    }
}
