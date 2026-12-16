<?php

namespace Tests\Feature;

use App\Mail\FortValeEmail;
use App\Models\User;
use App\Notifications\DueDateReminder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class NotificationDigestTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        // A Wednesday, so weekly summaries wait for Monday.
        $this->travelTo('2026-12-16 07:30:00');
    }

    public function test_daily_people_get_one_email_of_what_arrived_since_the_last_summary(): void
    {
        $person = User::factory()->create(['email' => 'sam@fortvale.test', 'digest_frequency' => 'daily']);
        $person->forceFill(['digest_sent_at' => now()->subDay()])->save();

        $person->notify(new DueDateReminder('Old news', 'Already summarised', '/contracts/1'));
        $person->notifications()->update(['created_at' => now()->subDays(2)]);
        $person->notify(new DueDateReminder('Boiler service due', 'Plant room ${{ recipient.email }}', '/maintenance/2'));
        $person->notify(new DueDateReminder('Read already', '', '/contracts/3'));
        $person->notifications->firstWhere('data.title', 'Read already')->markAsRead();

        $this->artisan('notifications:digest')->assertSuccessful();

        Mail::assertSentCount(1);
        Mail::assertSent(FortValeEmail::class, fn (FortValeEmail $mail): bool => $mail->hasTo('sam@fortvale.test')
            && $mail->emailSubject === 'Fort Vale: 1 thing for you'
            && str_contains($mail->text, '• Boiler service due – Plant room ${{ recipient.email }}')
            && ! str_contains($mail->text, 'Old news')
            && ! str_contains($mail->text, 'Read already'));
        $this->assertNotNull($person->fresh()->digest_sent_at);

        // Nothing new since: no second email.
        $this->artisan('notifications:digest')->assertSuccessful();
        Mail::assertSentCount(1);
    }

    public function test_weekly_waits_for_monday_and_off_or_deactivated_people_get_nothing(): void
    {
        $weekly = User::factory()->create(['email' => 'weekly@fortvale.test', 'digest_frequency' => 'weekly']);
        $off = User::factory()->create(['email' => 'off@fortvale.test']);
        $gone = User::factory()->create(['email' => 'gone@fortvale.test', 'digest_frequency' => 'daily']);
        $gone->forceFill(['deactivated_at' => now()->subDay()])->save();

        foreach ([$weekly, $off, $gone] as $person) {
            $person->notify(new DueDateReminder('Fridge check', '', '/fridges'));
        }

        $this->artisan('notifications:digest')->assertSuccessful();
        Mail::assertNothingSent();

        $this->travelTo('2026-12-21 07:30:00');
        $this->artisan('notifications:digest')->assertSuccessful();

        Mail::assertSentCount(1);
        Mail::assertSent(FortValeEmail::class, fn (FortValeEmail $mail): bool => $mail->hasTo('weekly@fortvale.test') && str_contains($mail->text, 'this week'));
    }

    public function test_people_choose_their_summary_in_settings(): void
    {
        $person = User::factory()->create(['username' => 'sam.lee', 'name' => 'Sam Lee', 'email' => 'sam@fortvale.test']);
        $this->actingAs($person);

        $this->get('/sam.lee/settings')->assertOk()->assertSee('Email me a summary of my bell');

        $this->put('/sam.lee/settings', [
            'name' => 'Sam Lee',
            'username' => 'sam.lee',
            'email' => 'sam@fortvale.test',
            'theme' => 'system',
            'digest_frequency' => 'weekly',
        ])->assertRedirect('/sam.lee/settings');
        $this->assertSame('weekly', $person->fresh()->digest_frequency);

        $this->put('/sam.lee/settings', [
            'name' => 'Sam Lee',
            'username' => 'sam.lee',
            'email' => 'sam@fortvale.test',
            'theme' => 'system',
            'digest_frequency' => 'hourly',
        ])->assertSessionHasErrors('digest_frequency');
    }
}
