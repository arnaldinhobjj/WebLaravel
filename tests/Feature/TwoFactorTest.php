<?php

namespace Tests\Feature;

use App\Http\Controllers\TwoFactorController;
use App\Mail\FortValeEmail;
use App\Models\AccessChange;
use App\Models\User;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->travelTo('2026-12-16 09:00:00');
        $this->user = User::factory()->create(['username' => 'alex.morgan', 'email' => 'alex@fortvale.test']);
    }

    private function codeNow(int $stepsAhead = 0): string
    {
        return Totp::codeAt(self::SECRET, intdiv(now()->getTimestamp(), 30) + $stepsAhead);
    }

    public function test_codes_match_the_rfc_6238_test_vector(): void
    {
        $secret = Totp::base32Encode('12345678901234567890');

        $this->assertSame('287082', Totp::codeAt($secret, 1));
        $this->assertSame(1, Totp::verify($secret, '287 082', null, 59));
        $this->assertNull(Totp::verify($secret, '287082', 1, 59));
        $this->assertNull(Totp::verify($secret, '287082', null, 59 + 120));
    }

    public function test_turning_it_on_needs_the_password_and_a_code_from_the_app(): void
    {
        $this->actingAs($this->user);

        $this->post(route('two-factor.start', $this->user), ['current_password' => 'wrong'])->assertSessionHasErrors('current_password', null, 'twoFactor');
        $this->post(route('two-factor.start', $this->user), ['current_password' => 'password'])->assertSessionHas(TwoFactorController::SETUP_KEY);
        $this->withSession([TwoFactorController::SETUP_KEY => self::SECRET]);
        $this->get(route('settings.edit', $this->user))->assertSee('JBSW Y3DP')->assertSee('otpauth://totp/', false)->assertSee('<svg', false);

        $this->post(route('two-factor.confirm', $this->user), ['code' => '000000'])->assertSessionHasErrors('code', null, 'twoFactor');
        $this->assertFalse($this->user->fresh()->hasTwoFactor());

        $this->post(route('two-factor.confirm', $this->user), ['code' => $this->codeNow()])
            ->assertSessionHas('status', 'Two-step sign-in is on.');
        $codes = session('recovery_codes');
        $this->assertCount(10, $codes);
        $this->assertTrue($this->user->fresh()->hasTwoFactor());
        $this->assertNotContains($codes[0], $this->user->fresh()->two_factor_recovery_codes, 'Recovery codes are stored hashed.');

        $this->delete(route('two-factor.destroy', $this->user), ['current_password' => 'password']);
        $this->assertFalse($this->user->fresh()->hasTwoFactor());
    }

    public function test_signing_in_asks_for_the_code_after_the_password(): void
    {
        $this->user->enableTwoFactor(self::SECRET, 0);

        $this->post('/login', ['email' => 'alex@fortvale.test', 'password' => 'password'])->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();
        $this->get(route('two-factor.challenge'))->assertOk()->assertSee('authenticator app');

        $this->post(route('two-factor.challenge'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertGuest();

        $code = $this->codeNow();
        $this->post(route('two-factor.challenge'), ['code' => $code])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($this->user);

        // The same code can't be used again, even straight away.
        $this->post('/logout');
        $this->post('/login', ['email' => 'alex@fortvale.test', 'password' => 'password']);
        $this->post(route('two-factor.challenge'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_a_recovery_code_works_once(): void
    {
        $codes = $this->user->enableTwoFactor(self::SECRET, 0);

        $this->post('/login', ['email' => 'alex@fortvale.test', 'password' => 'password']);
        $this->post(route('two-factor.challenge'), ['recovery_code' => strtoupper($codes[0])])
            ->assertSessionHas('status', 'Signed in with a recovery code. You have 9 left; you can make new ones in Settings.');
        $this->assertAuthenticatedAs($this->user);

        $this->post('/logout');
        $this->post('/login', ['email' => 'alex@fortvale.test', 'password' => 'password']);
        $this->post(route('two-factor.challenge'), ['recovery_code' => $codes[0]])->assertSessionHasErrors('recovery_code');
        $this->assertGuest();
    }

    public function test_the_code_step_expires_and_wrong_codes_are_limited(): void
    {
        $this->user->enableTwoFactor(self::SECRET, 0);

        $this->get(route('two-factor.challenge'))->assertRedirect(route('login'));

        $this->post('/login', ['email' => 'alex@fortvale.test', 'password' => 'password']);
        $this->travel(11)->minutes();
        $this->post(route('two-factor.challenge'), ['code' => $this->codeNow()])->assertRedirect(route('login'));
        $this->assertGuest();

        $this->post('/login', ['email' => 'alex@fortvale.test', 'password' => 'password']);
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->post(route('two-factor.challenge'), ['code' => '000000'])->assertSessionHasErrors('code');
        }
        $this->post(route('two-factor.challenge'), ['code' => $this->codeNow()])->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_someone_who_edits_people_can_turn_it_off_for_a_person(): void
    {
        $this->user->enableTwoFactor(self::SECRET, 0);
        $admin = User::factory()->withPermissions('people.view', 'people.edit')->create();
        $viewer = User::factory()->withPermissions('people.view')->create();

        $this->actingAs($viewer)->post(route('people.two-factor.reset', $this->user))->assertForbidden();
        $this->assertTrue($this->user->fresh()->hasTwoFactor());

        $this->actingAs($admin)->get(route('people.edit', $this->user))->assertSee('Turn off two-step sign-in');
        $this->post(route('people.two-factor.reset', $this->user))->assertRedirect(route('people.edit', $this->user));
        $this->assertFalse($this->user->fresh()->hasTwoFactor());
        $this->assertTrue(AccessChange::where('action', 'reset 2FA for')->where('subject_id', $this->user->id)->exists());
        Mail::assertSent(FortValeEmail::class, fn (FortValeEmail $mail): bool => $mail->hasTo($this->user->email) && str_contains($mail->text, 'turned off two-step sign-in for your account'));
    }

    public function test_it_cannot_be_turned_off_for_someone_who_can_do_more(): void
    {
        $boss = User::factory()->withPermissions('people.view', 'people.edit', 'tags.edit')->create();
        $boss->enableTwoFactor(self::SECRET, 0);
        $admin = User::factory()->withPermissions('people.view', 'people.edit')->create();

        $this->actingAs($admin)->post(route('people.two-factor.reset', $boss))
            ->assertRedirect(route('people.edit', $boss))->assertSessionHasErrors('account');

        $this->assertTrue($boss->fresh()->hasTwoFactor());
        Mail::assertNothingSent();
    }
}
