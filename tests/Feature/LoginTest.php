<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $user = User::factory()->create(['username' => 'alex.morgan']);

        foreach (['/', '/ticket', '/tags', '/alex.morgan/settings', '/actions/shared/x'] as $page) {
            $this->get($page)->assertRedirect('/login');
        }
        $this->post(route('tickets.store'))->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertSee('Sign in');
        $this->assertGuest();
        $this->assertNotNull($user);
    }

    public function test_signing_in_with_the_right_password(): void
    {
        $user = User::factory()->create(['email' => 'alex@fortvale.test']);

        $this->get('/ticket');
        $this->post('/login', ['email' => 'alex@fortvale.test', 'password' => 'password'])->assertRedirect('/ticket');

        $this->assertAuthenticatedAs($user);
        $this->get('/login')->assertRedirect();
    }

    public function test_a_wrong_password_is_refused_and_attempts_are_limited(): void
    {
        User::factory()->create(['email' => 'alex@fortvale.test']);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->post('/login', ['email' => 'alex@fortvale.test', 'password' => 'wrong'])
                ->assertSessionHasErrors(['email' => 'That email and password don’t match.']);
        }

        $this->post('/login', ['email' => 'alex@fortvale.test', 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertStringStartsWith('Too many attempts.', session('errors')->first('email'));
        $this->assertGuest();
    }

    public function test_one_address_trying_many_accounts_is_limited(): void
    {
        $user = User::factory()->create(['email' => 'alex@fortvale.test']);

        for ($attempt = 1; $attempt <= 30; $attempt++) {
            $this->post('/login', ['email' => "person{$attempt}@fortvale.test", 'password' => 'Winter2026'])
                ->assertSessionHasErrors(['email' => 'That email and password don’t match.']);
        }

        $this->post('/login', ['email' => 'alex@fortvale.test', 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertStringStartsWith('Too many attempts.', session('errors')->first('email'));
        $this->assertGuest();

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.8'])
            ->post('/login', ['email' => 'alex@fortvale.test', 'password' => 'password'])->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }

    public function test_behind_a_trusted_proxy_each_persons_own_address_is_limited(): void
    {
        config(['trustedproxy.proxies' => '10.0.0.1']);
        $user = User::factory()->create(['email' => 'alex@fortvale.test']);
        $viaProxy = fn (string $address) => $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])->withHeader('X-Forwarded-For', $address);

        for ($attempt = 1; $attempt <= 30; $attempt++) {
            $viaProxy('203.0.113.5')->post('/login', ['email' => "person{$attempt}@fortvale.test", 'password' => 'Winter2026']);
        }
        $viaProxy('203.0.113.5')->post('/login', ['email' => 'alex@fortvale.test', 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertStringStartsWith('Too many attempts.', session('errors')->first('email'));
        $this->assertGuest();

        $viaProxy('203.0.113.6')->post('/login', ['email' => 'alex@fortvale.test', 'password' => 'password'])->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }

    public function test_without_trusted_proxies_a_forwarded_address_is_ignored(): void
    {
        User::factory()->create(['email' => 'alex@fortvale.test']);

        for ($attempt = 1; $attempt <= 30; $attempt++) {
            $this->withHeader('X-Forwarded-For', "203.0.113.{$attempt}")->post('/login', ['email' => "person{$attempt}@fortvale.test", 'password' => 'Winter2026']);
        }

        $this->withHeader('X-Forwarded-For', '203.0.113.99')->post('/login', ['email' => 'alex@fortvale.test', 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertStringStartsWith('Too many attempts.', session('errors')->first('email'));
        $this->assertGuest();
    }

    public function test_signing_out(): void
    {
        $this->actingAs(User::factory()->create())->post('/logout')->assertRedirect('/login');

        $this->assertGuest();
    }
}
