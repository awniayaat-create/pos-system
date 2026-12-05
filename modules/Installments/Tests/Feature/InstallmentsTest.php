<?php

namespace Modules\Installments\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Customers\Models\Customer;
use Modules\Customers\Services\CustomerLedger;
use Modules\Installments\Models\InstallmentPlan;
use Tests\Support\PosFixtures;
use Tests\TestCase;

class InstallmentsTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    private function owing(int $amount): Customer
    {
        $customer = Customer::factory()->create(['phone' => '07701234567']);
        app(CustomerLedger::class)->post($customer->id, 'opening', $amount);

        return $customer;
    }

    public function test_a_plan_splits_the_debt_and_payments_settle_the_oldest_first(): void
    {
        $manager = User::factory()->role('manager')->create();
        $customer = $this->owing(1000000);

        // Not more than the debt.
        $this->actingAs($manager)->post(route('admin.installments.store'), ['customer_id' => $customer->id, 'title' => 'Phone', 'total' => 1000001, 'count' => 3, 'frequency' => 'monthly', 'starts_on' => '2027-01-31'])
            ->assertSessionHasErrors('total');

        $this->actingAs($manager)->post(route('admin.installments.store'), ['customer_id' => $customer->id, 'title' => 'Phone', 'total' => 1000000, 'count' => 3, 'frequency' => 'monthly', 'starts_on' => '2027-01-31', 'step' => 250])
            ->assertSessionHasNoErrors();
        $plan = InstallmentPlan::with('dues')->first();
        $this->assertSame([333250, 333250, 333500], $plan->dues->pluck('amount')->all());
        $this->assertSame(['2027-01-31', '2027-02-28', '2027-03-31'], $plan->dues->map(fn ($d) => $d->due_on->toDateString())->all());

        // A debt payment at the back office: 400,000 settles the first and part of the second.
        $cash = (int) DB::table('payment_methods')->where('type', 'cash')->value('id');
        $this->actingAs($manager)->post(route('admin.customers.payments', $customer), ['amount' => 400000, 'method_id' => $cash])->assertSessionHasNoErrors();
        $dues = $plan->dues()->get();
        $this->assertNotNull($dues[0]->paid_at);
        $this->assertSame(66750, $dues[1]->paid);
        $this->assertNull($dues[1]->paid_at);

        $this->actingAs($manager)->post(route('admin.customers.payments', $customer), ['amount' => 600000, 'method_id' => $cash])->assertSessionHasNoErrors();
        $this->assertSame('done', $plan->fresh()->status);
    }

    public function test_overdue_list_reminder_and_cancel(): void
    {
        $manager = User::factory()->role('manager')->create();
        $customer = $this->owing(90000);
        $this->actingAs($manager)->post(route('admin.installments.store'), ['customer_id' => $customer->id, 'title' => 'Fridge', 'total' => 90000, 'count' => 3, 'frequency' => 'weekly', 'starts_on' => now(config('pos.timezone'))->subWeeks(2)->toDateString()]);
        $plan = InstallmentPlan::first();

        $this->actingAs($manager)->get(route('admin.installments.index', ['state' => 'overdue']))->assertOk()
            ->assertInertia(fn ($p) => $p->component('Installments::Index', false)->where('overdue.count', 2)->where('overdue.amount', 60000)->has('plans.data', 1));

        $link = $this->actingAs($manager)->postJson(route('admin.installments.remind', $plan))->assertOk()->json('link');
        $this->assertStringStartsWith('https://wa.me/9647701234567', $link);

        $this->actingAs($manager)->post(route('admin.installments.cancel', $plan))->assertRedirect();
        $this->assertSame('cancelled', $plan->fresh()->status);
        $this->assertSame(90000, $customer->fresh()->balance); // the debt stays

        $cashier = User::factory()->role('cashier')->create();
        $this->actingAs($cashier)->post(route('admin.installments.store'), [])->assertForbidden();
    }
}
