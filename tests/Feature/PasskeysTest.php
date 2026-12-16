<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Laravel\Passkeys\Passkey;
use Laravel\Passkeys\Passkeys;
use Tests\TestCase;

class PasskeysTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['username' => 'alex.morgan', 'email' => 'alex@fortvale.test']);
    }

    private function passkeyFor(User $user, string $name): Passkey
    {
        return $user->passkeys()->create(['name' => $name, 'credential_id' => 'cred-'.$name, 'credential' => ['publicKey' => 'x']]);
    }

    public function test_adding_a_passkey_needs_a_recently_confirmed_password(): void
    {
        $this->actingAs($this->user);

        $this->get(route('settings.edit', $this->user))->assertSee('Passkeys')->assertSee(route('password.confirm'));
        $this->getJson(route('passkey.registration-options'))->assertStatus(423);

        $this->post(route('password.confirm'), ['password' => 'wrong'])->assertSessionHasErrors('password');
        $this->post(route('password.confirm'), ['password' => 'password'])->assertRedirect(route('settings.edit', $this->user).'#passkeys-title');

        $this->get(route('settings.edit', $this->user))->assertSee('data-passkey-register', false);
        $this->getJson(route('passkey.registration-options'))->assertOk()->assertJsonPath('options.user.name', 'alex@fortvale.test');
    }

    public function test_people_can_remove_their_own_passkeys_only(): void
    {
        $mine = $this->passkeyFor($this->user, 'laptop');
        $theirs = $this->passkeyFor(User::factory()->create(), 'pixel-tablet');
        $this->actingAs($this->user)->withSession(['auth.password_confirmed_at' => now()->getTimestamp()]);

        $this->get(route('settings.edit', $this->user))->assertSee('laptop')->assertDontSee('pixel-tablet');
        $this->delete(route('passkey.destroy', $theirs))->assertForbidden();
        $this->delete(route('passkey.destroy', $mine))->assertSessionHas('status', 'Passkey removed.');

        $this->assertModelMissing($mine);
        $this->assertModelExists($theirs);
    }

    public function test_the_sign_in_page_offers_passkeys_and_deactivated_accounts_cannot_use_them(): void
    {
        $this->get('/login')->assertSee('Sign in with a passkey');
        $this->getJson(route('passkey.login-options'))->assertOk()->assertJsonStructure(['options' => ['challenge']]);

        $passkey = $this->passkeyFor($this->user, 'laptop');
        $this->assertTrue(Passkeys::allowsLogin(new Request, $passkey));

        $this->user->deactivate();
        $this->assertFalse(Passkeys::allowsLogin(new Request, $passkey->fresh()));
    }
}
