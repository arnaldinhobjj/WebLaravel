<?php

namespace Tests\Feature;

use App\Mail\FortValeEmail;
use App\Models\User;
use App\Support\AccountAlerts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PersonSignInChangesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        // Someone has to keep being able to edit tags and people (AccessGuard).
        User::factory()->withPermissions('tags.edit', 'people.edit')->create();
        $this->admin = User::factory()->withPermissions('tags.view', 'people.view', 'people.edit')->create(['name' => 'Alex Morgan']);
    }

    public function test_setting_someones_password_or_email_emails_them(): void
    {
        $sam = User::factory()->create(['email' => 'sam@fortvale.test']);

        $this->actingAs($this->admin)->put(route('people.update', $sam), ['name' => $sam->name, 'email' => 'sam@fortvale.test', 'password' => 'Set-by-admin-2026'])
            ->assertSessionHasNoErrors();
        $this->put(route('people.update', $sam), ['name' => $sam->name, 'email' => 'sam.new@fortvale.test'])->assertSessionHasNoErrors();

        Mail::assertSent(FortValeEmail::class, fn (FortValeEmail $mail): bool => $mail->hasTo('sam@fortvale.test') && str_contains($mail->text, 'Alex Morgan set a new password for your account'));
        Mail::assertSent(FortValeEmail::class, fn (FortValeEmail $mail): bool => $mail->hasTo('sam@fortvale.test') && str_contains($mail->text, 'changed your account’s email to sam.new@fortvale.test'));
        Mail::assertSentCount(2);
    }

    public function test_someone_who_can_do_more_keeps_their_password_and_email(): void
    {
        $boss = User::factory()->withPermissions('people.view', 'people.edit', 'tags.edit')->create(['email' => 'boss@fortvale.test']);
        $hash = $boss->password;

        $this->actingAs($this->admin)->put(route('people.update', $boss), ['name' => $boss->name, 'email' => 'boss@fortvale.test', 'password' => 'Taken-over-2026'])
            ->assertSessionHasErrors(['password' => AccountAlerts::REFUSED]);
        $this->put(route('people.update', $boss), ['name' => $boss->name, 'email' => 'mine@fortvale.test'])
            ->assertSessionHasErrors(['email' => AccountAlerts::REFUSED]);

        $this->assertSame($hash, $boss->fresh()->password);
        $this->assertSame('boss@fortvale.test', $boss->fresh()->email);
        Mail::assertNothingSent();

        // Other details can still be edited.
        $this->put(route('people.update', $boss), ['name' => 'The Boss', 'email' => 'boss@fortvale.test'])->assertSessionHasNoErrors();
        $this->assertSame('The Boss', $boss->fresh()->name);
    }

    public function test_people_can_change_their_own_without_an_email(): void
    {
        $this->actingAs($this->admin)->put(route('people.update', $this->admin), ['name' => 'Alex Morgan', 'email' => $this->admin->email, 'password' => 'My-own-new-2026'])
            ->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('My-own-new-2026', $this->admin->fresh()->password));
        Mail::assertNothingSent();
    }
}
