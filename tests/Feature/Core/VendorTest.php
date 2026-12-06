<?php

namespace Tests\Feature\Core;

use App\Core\Subscription\SubscriptionCode;
use App\Models\ShopSignup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VendorTest extends TestCase
{
    use RefreshDatabase;

    private array $keys;

    protected function setUp(): void
    {
        parent::setUp();
        $this->keys = SubscriptionCode::keyPair();
        config(['subscription.vendor' => true, 'subscription.private_key' => $this->keys['private'], 'subscription.vendor_phone' => '07701234567']);
    }

    private function signup(array $extra = [])
    {
        return $this->post(route('signup.store'), $extra + [
            'shop' => 'Al-Noor Market', 'owner' => 'Ali', 'phone' => '0770 123 4567', 'city' => 'Basra', 'business' => 'market', 'plan' => 'pro', 'branches' => 2,
        ]);
    }

    public function test_a_shop_signs_up_on_the_public_page(): void
    {
        $this->get(route('signup'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('Vendor/Signup')->has('plans', 3)->where('done', false));

        $this->signup()->assertRedirect(route('signup'));
        $this->get(route('signup'))->assertInertia(fn ($page) => $page->where('done', true));
        $shop = ShopSignup::sole();
        $this->assertSame('new', $shop->status);
        $this->assertSame('https://wa.me/9647701234567', $shop->whatsapp());

        // A bot filling the hidden field is thanked and ignored; a bad phone is refused.
        $this->signup(['website' => 'spam.example'])->assertRedirect();
        $this->signup(['phone' => 'call me'])->assertSessionHasErrors('phone');
        $this->assertSame(1, ShopSignup::count());
    }

    public function test_only_the_vendor_server_has_the_page(): void
    {
        config(['subscription.vendor' => false]);
        $this->get(route('signup'))->assertNotFound();
        $this->signup()->assertNotFound();
    }

    public function test_the_vendor_issues_a_code_the_shop_can_use(): void
    {
        $vendor = User::factory()->role('owner')->create();
        $shop = ShopSignup::create(['shop' => 'Al-Noor', 'owner' => 'Ali', 'phone' => '07701234567', 'business' => 'shop', 'plan' => 'basic']);

        $this->actingAs($vendor)->get(route('admin.shops.index', ['status' => 'new']))->assertOk()
            ->assertInertia(fn ($page) => $page->component('Vendor/Shops')->where('shops.data.0.shop', 'Al-Noor')->where('canIssue', true));

        $this->travelTo(now()->setDate(2026, 12, 6)->setTime(12, 0));
        $this->actingAs($vendor)->post(route('admin.shops.issue', $shop), ['plan' => 'pro', 'months' => 3])->assertRedirect();
        $shop->refresh();
        $this->assertSame('active', $shop->status);
        $this->assertSame('2027-03-06', $shop->code_until->toDateString());
        $payload = SubscriptionCode::verify($shop->code, $this->keys['public']);
        $this->assertSame(['Al-Noor', 'pro', '2027-03-06', 3], [$payload['shop'], $payload['plan'], $payload['until'], $payload['registers']]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'subscription.issued']);

        // Renewing adds to the paid period.
        $this->actingAs($vendor)->post(route('admin.shops.issue', $shop), ['plan' => 'pro', 'months' => 1]);
        $this->assertSame('2027-04-06', $shop->refresh()->code_until->toDateString());

        $this->actingAs($vendor)->put(route('admin.shops.update', $shop), ['status' => 'contacted', 'notes' => 'Wants a scale'])->assertRedirect();
        $this->assertSame('Wants a scale', $shop->refresh()->notes);
    }

    public function test_managers_of_a_shop_do_not_see_the_vendor_pages(): void
    {
        $manager = User::factory()->role('manager')->create();
        $shop = ShopSignup::create(['shop' => 'X', 'owner' => 'Y', 'phone' => '07701234567', 'business' => 'shop', 'plan' => 'basic']);
        $this->actingAs($manager)->get(route('admin.shops.index'))->assertForbidden();
        $this->actingAs($manager)->post(route('admin.shops.issue', $shop), ['plan' => 'pro', 'months' => 1])->assertForbidden();
    }
}
