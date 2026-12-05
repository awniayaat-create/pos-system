<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_sends_guests_to_login_and_users_to_the_dashboard(): void
    {
        $this->get('/')->assertRedirect(route('login'));
        $this->actingAs(User::factory()->owner()->create())->get('/')->assertRedirect(route('dashboard'));
    }
}
