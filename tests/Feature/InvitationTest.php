<?php

namespace Tests\Feature;

use App\Mail\FortValeEmail;
use App\Models\User;
use App\Support\Invitations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class InvitationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->travelTo('2026-12-16 09:00:00');
        $this->admin = User::factory()->withPermissions('tags.view', 'people.view', 'people.create', 'people.edit')->create(['name' => 'Alex Morgan']);
    }

    private function sentLinkTo(string $email): string
    {
        $link = null;
        Mail::assertSent(FortValeEmail::class, function (FortValeEmail $mail) use ($email, &$link): bool {
            $link = $mail->link;

            return $mail->hasTo($email);
        });

        return $link;
    }

    public function test_a_person_added_without_a_password_is_emailed_an_invite_and_chooses_their_own(): void
    {
        $this->actingAs($this->admin)->post(route('people.store'), ['name' => 'Sam Patel', 'email' => 'sam@fortvale.test'])
            ->assertSessionHas('status', 'Sam Patel added. We’ve emailed sam@fortvale.test an invite to choose a password; it works for a week.');
        $sam = User::where('email', 'sam@fortvale.test')->firstOrFail();
        $link = $this->sentLinkTo('sam@fortvale.test');
        $token = basename((string) parse_url($link, PHP_URL_PATH));

        $this->post('/logout');
        $this->travel(6)->days();
        $this->get($link)->assertOk()->assertSee('Choose a password');
        $this->post(route('invite.update'), ['token' => $token, 'email' => 'sam@fortvale.test', 'password' => 'Sams-own-2026', 'password_confirmation' => 'Sams-own-2026'])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($sam);
        $this->assertTrue(Hash::check('Sams-own-2026', $sam->fresh()->password));
        $this->assertNotNull($sam->fresh()->last_login_at);
    }

    public function test_an_invite_expires_after_a_week_and_can_be_sent_again(): void
    {
        $this->actingAs($this->admin)->post(route('people.store'), ['name' => 'Sam Patel', 'email' => 'sam@fortvale.test']);
        $sam = User::where('email', 'sam@fortvale.test')->firstOrFail();
        $token = basename((string) parse_url($this->sentLinkTo('sam@fortvale.test'), PHP_URL_PATH));

        $this->travel(8)->days();
        $this->get(route('people.edit', $sam))->assertSee('Send invite email');
        $this->post(route('people.invite', $sam))->assertSessionHas('status', 'Invite sent to sam@fortvale.test. It works for a week.');
        Mail::assertSent(FortValeEmail::class, 2);

        $this->post('/logout');
        $this->post(route('invite.update'), ['token' => $token, 'email' => 'sam@fortvale.test', 'password' => 'Sams-own-2026', 'password_confirmation' => 'Sams-own-2026'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_a_password_reset_link_is_not_an_invite_and_does_not_cancel_one(): void
    {
        $this->actingAs($this->admin)->post(route('people.store'), ['name' => 'Sam Patel', 'email' => 'sam@fortvale.test']);
        $sam = User::where('email', 'sam@fortvale.test')->firstOrFail();
        $inviteToken = basename((string) parse_url($this->sentLinkTo('sam@fortvale.test'), PHP_URL_PATH));
        $resetToken = Password::broker()->createToken($sam);
        $this->post('/logout');

        $this->post(route('invite.update'), ['token' => $resetToken, 'email' => 'sam@fortvale.test', 'password' => 'Sams-own-2026', 'password_confirmation' => 'Sams-own-2026'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post(route('invite.update'), ['token' => $inviteToken, 'email' => 'sam@fortvale.test', 'password' => 'Sams-own-2026', 'password_confirmation' => 'Sams-own-2026'])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($sam);
    }

    public function test_an_invite_cannot_be_used_once_the_person_has_signed_in(): void
    {
        $this->actingAs($this->admin)->post(route('people.store'), ['name' => 'Sam Patel', 'email' => 'sam@fortvale.test']);
        $sam = User::where('email', 'sam@fortvale.test')->firstOrFail();
        $token = basename((string) parse_url($this->sentLinkTo('sam@fortvale.test'), PHP_URL_PATH));
        $sam->forceFill(['password' => 'Chosen-already-2026', 'last_login_at' => now()])->save();
        $this->post('/logout');

        $this->post(route('invite.update'), ['token' => $token, 'email' => 'sam@fortvale.test', 'password' => 'Sams-own-2026', 'password_confirmation' => 'Sams-own-2026'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertTrue(Hash::check('Chosen-already-2026', $sam->fresh()->password));
    }

    public function test_the_admin_is_told_when_the_invite_email_could_not_be_sent(): void
    {
        $this->mock(Invitations::class)->shouldReceive('send')->once()->andReturnFalse();

        $this->actingAs($this->admin)->post(route('people.store'), ['name' => 'Sam Patel', 'email' => 'sam@fortvale.test'])
            ->assertSessionHas('status', 'Sam Patel added, but the invite email couldn’t be sent. Try “Send invite email” again later.');
    }

    public function test_the_link_in_the_invite_uses_the_app_address_not_the_request_host(): void
    {
        config(['app.url' => 'https://fortvale.test']);

        $this->actingAs($this->admin)->post(route('people.store'), ['name' => 'Sam Patel', 'email' => 'sam@fortvale.test'], ['Host' => 'evil.example']);

        $this->assertStringStartsWith('https://fortvale.test/invite/', $this->sentLinkTo('sam@fortvale.test'));
    }

    public function test_typing_a_password_sends_no_invite(): void
    {
        $this->actingAs($this->admin)->post(route('people.store'), ['name' => 'Sam Patel', 'email' => 'sam@fortvale.test', 'password' => 'Typed-in-2026'])
            ->assertSessionHas('status', 'Sam Patel added. They can sign in as sam@fortvale.test.');

        Mail::assertNothingSent();
        $this->assertTrue(Hash::check('Typed-in-2026', User::where('email', 'sam@fortvale.test')->value('password')));
    }
}
