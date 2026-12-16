<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Tests\TestCase;

class SocialLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.google' => ['client_id' => 'id', 'client_secret' => 'secret', 'domain' => 'fortvale.test', 'redirect' => '/login/google/callback'],
            'services.microsoft' => ['client_id' => 'id', 'client_secret' => 'secret', 'tenant' => 'contoso-tenant-id', 'redirect' => '/login/microsoft/callback'],
        ]);
    }

    private ?SocialiteUser $account = null;

    private bool $driverMocked = false;

    /**
     * What Microsoft or Google say about who signed in, on the next callback.
     *
     * @param  array<string, mixed>  $raw
     */
    private function returnsAccount(string $provider, string $email, array $raw = []): void
    {
        $this->account = (new SocialiteUser)->setRaw($raw)->map(['id' => '1', 'email' => $email, 'name' => 'Someone']);

        if (! $this->driverMocked) {
            $this->driverMocked = true;
            $driver = Mockery::mock(Provider::class);
            $driver->shouldReceive('user')->andReturnUsing(fn (): SocialiteUser => $this->account);
            Socialite::shouldReceive('driver')->andReturn($driver);
        }
    }

    public function test_the_buttons_show_only_for_providers_that_are_set_up(): void
    {
        $this->get('/login')->assertSee('Sign in with Microsoft')->assertSee('Sign in with Google');

        config(['services.microsoft.tenant' => 'common', 'services.google.client_id' => null]);
        $this->get('/login')->assertDontSee('Sign in with Microsoft')->assertDontSee('Sign in with Google');
        $this->get('/login/microsoft/redirect')->assertNotFound();

        config(['services.microsoft.tenant' => '9188040D-6C67-4C5B-B112-36A304B66DAD']);
        $this->get('/login')->assertDontSee('Sign in with Microsoft');
    }

    public function test_a_person_signs_in_with_the_account_that_has_their_email(): void
    {
        $user = User::factory()->create(['email' => 'alex@fortvale.test']);
        $this->returnsAccount('microsoft', 'Alex@Fortvale.test');

        $this->get('/login/microsoft/callback')->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_unknown_unverified_or_other_domain_accounts_are_refused(): void
    {
        User::factory()->create(['email' => 'alex@fortvale.test']);

        $this->returnsAccount('google', 'alex@fortvale.test', ['email_verified' => false, 'hd' => 'fortvale.test']);
        $this->get('/login/google/callback')->assertRedirect(route('login'))->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->returnsAccount('google', 'alex@fortvale.test', ['email_verified' => true, 'hd' => 'elsewhere.test']);
        $this->get('/login/google/callback')->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->returnsAccount('google', 'stranger@fortvale.test', ['email_verified' => true, 'hd' => 'fortvale.test']);
        $this->get('/login/google/callback')->assertSessionHasErrors(['email' => 'No Fort Vale account uses stranger@fortvale.test. Ask whoever looks after people in Fort Vale to add you.']);
        $this->assertGuest();
    }

    public function test_deactivated_people_are_refused_and_two_step_still_asks_for_the_code(): void
    {
        $user = User::factory()->create(['email' => 'alex@fortvale.test']);
        $user->deactivate();
        $this->returnsAccount('microsoft', 'alex@fortvale.test');
        $this->get('/login/microsoft/callback')->assertSessionHasErrors('email');
        $this->assertGuest();

        $user->reactivate();
        $user->enableTwoFactor('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP', 0);
        $this->get('/login/microsoft/callback')->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();
    }
}
