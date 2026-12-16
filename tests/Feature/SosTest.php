<?php

namespace Tests\Feature;

use App\Mail\FortValeEmail;
use App\Models\OnCallWeek;
use App\Models\SosAlert;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SosTest extends TestCase
{
    use RefreshDatabase;

    private User $sam;

    private User $monitor;

    private User $onCall;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->travelTo('2026-12-09 18:00:00');
        $this->sam = User::factory()->withPermissions('lone_working.view', 'lone_working.create')->create(['name' => 'Sam Okafor']);
        $this->monitor = User::factory()->withPermissions('lone_working.view', 'lone_working.monitor')->create(['name' => 'Mia Monitor', 'email' => 'mia@fortvale.test']);
        $this->onCall = User::factory()->withPermissions('lone_working.view')->create(['name' => 'Olu Oncall', 'email' => 'olu@fortvale.test']);
        OnCallWeek::create(['week_starting' => '2026-12-07', 'user_id' => $this->onCall->id, 'phone' => '07700 900123']);
    }

    public function test_an_sos_alerts_on_call_and_monitors_with_the_location(): void
    {
        $retired = User::factory()->withPermissions('lone_working.monitor')->create(['email' => 'gone@fortvale.test']);
        $retired->deactivate();
        $this->actingAs($this->sam)->post(route('lone-working.start'), ['location' => 'Plant room', 'phone' => '07700 900555', 'finish_at' => '20:00', 'check_every_minutes' => 60]);

        $this->get(route('lone-working.index'))->assertSee('SOS – I need help');
        $this->post(route('sos.store'), ['latitude' => '51.5007', 'longitude' => '-0.1246', 'accuracy' => '12.4'])
            ->assertSessionHas('status', 'SOS sent. Whoever is on call and the lone working monitors have been alerted.');

        $alert = SosAlert::sole();
        $this->assertSame(['Plant room', 51.5007, -0.1246, 12], [$alert->location, $alert->latitude, $alert->longitude, $alert->accuracy_metres]);
        $this->get(route('lone-working.index'))->assertSee('Your SOS was sent at 18:00')->assertSee('07700 900123')->assertDontSee('SOS – I need help');

        foreach (['mia@fortvale.test', 'olu@fortvale.test'] as $address) {
            Mail::assertSent(FortValeEmail::class, fn (FortValeEmail $mail): bool => $mail->hasTo($address) && str_contains($mail->text, 'Where: Plant room') && str_contains($mail->text, 'openstreetmap.org/?mlat=51.5007'));
        }
        Mail::assertSentCount(2);
        $this->assertSame('SOS from Sam Okafor', $this->onCall->notifications()->sole()->data['title']);
        $this->assertSame(0, $this->sam->notifications()->count());

        // Pressing again while nobody has answered sends it again, without a second alert.
        $this->post(route('sos.store'))->assertSessionHas('status', 'Your SOS from 18:00 has been sent again. Help is being called.');
        $this->assertSame(1, SosAlert::count());
        $this->assertSame(2, $this->monitor->notifications()->count());
    }

    public function test_someone_says_they_are_dealing_with_it_and_closes_it(): void
    {
        $this->actingAs($this->sam)->post(route('sos.store'), ['location' => 'Car park C']);
        $alert = SosAlert::sole();

        $bystander = User::factory()->withPermissions('lone_working.view')->create();
        $this->actingAs($bystander)->post(route('sos.acknowledge', $alert))->assertForbidden();
        $this->get(route('lone-working.index'))->assertDontSee('Car park C');

        $this->actingAs($this->onCall)->get(route('lone-working.index'))->assertSee('Car park C')->assertSee('I’m dealing with it');
        $this->post(route('sos.acknowledge', $alert))->assertSessionHas('status', 'You are dealing with Sam Okafor’s SOS. The others can see that.');
        $this->actingAs($this->monitor)->post(route('sos.acknowledge', $alert))->assertSessionHas('status', 'Someone is already dealing with that SOS.');
        $this->get(route('lone-working.index'))->assertSee('Olu Oncall is dealing with it');
        $this->actingAs($this->sam)->get(route('lone-working.index'))->assertSee('Olu Oncall is dealing with it.');

        $this->actingAs($this->monitor)->post(route('sos.resolve', $alert))->assertSessionHasErrors(['note' => 'Say how it was resolved.']);
        $this->post(route('sos.resolve', $alert), ['note' => 'Found Sam, twisted ankle, first aider with him'])->assertSessionHas('status', 'SOS closed.');
        $this->assertNotNull($alert->fresh()->resolved_at);
        $this->actingAs($this->sam)->get(route('lone-working.index'))->assertSee('SOS – I need help');
    }

    public function test_the_person_can_cancel_a_false_alarm(): void
    {
        $this->actingAs($this->sam)->post(route('sos.store'));
        $alert = SosAlert::sole();

        $this->post(route('sos.resolve', $alert))->assertSessionHas('status', 'SOS closed.');
        $this->assertSame('Cancelled by them: I’m OK.', $alert->fresh()->resolve_note);
    }

    public function test_an_unanswered_sos_rings_the_bell_again_every_five_minutes(): void
    {
        $this->actingAs($this->sam)->post(route('sos.store'));
        $this->assertSame(1, $this->monitor->notifications()->count());

        $this->travelTo('2026-12-09 18:03:00');
        $this->artisan('reminders:send', ['--lone-working' => true])->assertSuccessful();
        $this->assertSame(1, $this->monitor->notifications()->count());

        $this->travelTo('2026-12-09 18:05:30');
        $this->artisan('reminders:send', ['--lone-working' => true]);
        $this->artisan('reminders:send', ['--lone-working' => true]);
        $this->assertSame(2, $this->monitor->notifications()->count());

        $this->actingAs($this->onCall)->post(route('sos.acknowledge', SosAlert::sole()));
        $this->travelTo('2026-12-09 18:11:00');
        $this->artisan('reminders:send', ['--lone-working' => true]);
        $this->assertSame(2, $this->monitor->notifications()->count());
        Mail::assertSentCount(2);
    }
}
