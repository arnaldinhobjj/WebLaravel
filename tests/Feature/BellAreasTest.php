<?php

namespace Tests\Feature;

use App\Mail\FortValeEmail;
use App\Models\User;
use App\Notifications\DueDateReminder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class BellAreasTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
    }

    public function test_each_area_can_be_bell_only_bell_and_email_or_off(): void
    {
        $person = User::factory()->create([
            'email' => 'sam@fortvale.test',
            'bell_areas' => ['finance' => 'email', 'governance' => 'off'],
        ]);

        $person->notify(new DueDateReminder('Contract notice due', 'Cleaning ${{ recipient.email }}', route('contracts.show', 3, false)));
        $person->notify(new DueDateReminder('Data request due', 'Reply by Friday', route('data-requests.show', 4, false)));
        $person->notify(new DueDateReminder('Fridge not read', 'Kitchen', route('fridges.index', [], false)));

        $this->assertSame(['Contract notice due', 'Fridge not read'], $person->notifications()->get()->pluck('data.title')->sort()->values()->all());
        Mail::assertSentCount(1);
        Mail::assertSent(FortValeEmail::class, fn (FortValeEmail $mail): bool => $mail->hasTo('sam@fortvale.test')
            && $mail->emailSubject === 'Fort Vale: Contract notice due'
            && str_contains($mail->text, 'Cleaning ${{ recipient.email }}')
            && $mail->link === rtrim(config('app.url'), '/').'/contracts/3');
    }

    public function test_lone_working_alerts_arrive_even_when_security_is_off(): void
    {
        $person = User::factory()->create(['bell_areas' => ['security' => 'off']]);

        $person->notify(new DueDateReminder('SOS from Jo', 'Plant room', route('lone-working.index', [], false).'#sos-1'));
        $person->notify(new DueDateReminder('CCTV request', 'Car park', route('cctv.show', 2, false)));

        $this->assertSame(['SOS from Jo'], $person->notifications->pluck('data.title')->all());
    }

    public function test_people_choose_their_areas_in_settings(): void
    {
        $person = User::factory()->create(['username' => 'sam.lee', 'name' => 'Sam Lee', 'email' => 'sam@fortvale.test']);
        $this->actingAs($person);
        $payload = ['name' => 'Sam Lee', 'username' => 'sam.lee', 'email' => 'sam@fortvale.test', 'theme' => 'system'];

        $this->get('/sam.lee/settings')->assertOk()->assertSee('Bell by area')->assertSee('name="bell_areas[finance]"', false);

        $this->put('/sam.lee/settings', $payload + ['bell_areas' => ['finance' => 'off', 'it' => 'email', 'made-up' => 'off']])
            ->assertRedirect('/sam.lee/settings');
        $saved = $person->fresh()->bell_areas;
        ksort($saved);
        $this->assertSame(['finance' => 'off', 'it' => 'email'], $saved);

        $this->put('/sam.lee/settings', $payload + ['bell_areas' => ['finance' => 'sms']])
            ->assertSessionHasErrors('bell_areas.finance');
    }
}
