<?php

namespace Tests\Feature;

use App\Http\Controllers\PasswordResetController;
use App\Mail\FortValeEmail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->travelTo('2026-12-16 09:00:00');
        $this->user = User::factory()->create(['name' => 'Alex Morgan', 'email' => 'alex@fortvale.test']);
    }

    /**
     * The reset link from the email sent to Alex.
     */
    private function sentLink(): string
    {
        $link = null;
        Mail::assertSent(FortValeEmail::class, function (FortValeEmail $mail) use (&$link): bool {
            $link = $mail->link;

            return $mail->hasTo('alex@fortvale.test');
        });

        return $link;
    }

    public function test_a_person_can_choose_a_new_password_from_the_emailed_link(): void
    {
        $this->get('/login')->assertSee('Forgot your password?');
        $this->post(route('password.email'), ['email' => ' Alex@Fortvale.test '])->assertSessionHas('status', PasswordResetController::SENT);

        $link = $this->sentLink();
        $this->get($link)->assertOk()->assertSee('alex@fortvale.test');
        parse_str((string) parse_url($link, PHP_URL_QUERY), $query);
        $token = basename((string) parse_url($link, PHP_URL_PATH));

        $this->post(route('password.update'), ['token' => $token, 'email' => $query['email'], 'password' => 'Brand-new-2026', 'password_confirmation' => 'Brand-new-2026'])
            ->assertRedirect(route('login'));
        $this->assertTrue(Hash::check('Brand-new-2026', $this->user->fresh()->password));

        // The link works once.
        $this->post(route('password.update'), ['token' => $token, 'email' => $query['email'], 'password' => 'Another-2026', 'password_confirmation' => 'Another-2026'])
            ->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check('Brand-new-2026', $this->user->fresh()->password));
    }

    public function test_the_emailed_link_uses_the_app_address_not_the_request_host(): void
    {
        config(['app.url' => 'https://fortvale.test']);

        $this->post(route('password.email'), ['email' => 'alex@fortvale.test'], ['Host' => 'evil.example']);

        $this->assertStringStartsWith('https://fortvale.test/reset-password/', $this->sentLink());
    }

    public function test_unknown_and_deactivated_addresses_get_the_same_answer_and_no_email(): void
    {
        $this->post(route('password.email'), ['email' => 'nobody@fortvale.test'])->assertSessionHas('status', PasswordResetController::SENT);

        $this->user->deactivate();
        $this->post(route('password.email'), ['email' => 'alex@fortvale.test'])->assertSessionHas('status', PasswordResetController::SENT);

        Mail::assertNothingSent();
    }

    public function test_the_link_expires_after_an_hour(): void
    {
        $this->post(route('password.email'), ['email' => 'alex@fortvale.test']);
        $token = basename((string) parse_url($this->sentLink(), PHP_URL_PATH));

        $this->travel(61)->minutes();
        $this->post(route('password.update'), ['token' => $token, 'email' => 'alex@fortvale.test', 'password' => 'Brand-new-2026', 'password_confirmation' => 'Brand-new-2026'])
            ->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check('password', $this->user->fresh()->password));
    }
}
