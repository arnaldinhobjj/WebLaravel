<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\Building;
use App\Models\Incident;
use App\Models\User;
use App\Services\Workflows\HostResolver;
use App\Support\UrgentAlerts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class UrgentAlertsTest extends TestCase
{
    use RefreshDatabase;

    private const WEBHOOK = 'https://hooks.example.com/workflows/abc123';

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Http::fake(['*' => Http::response('', 202)]);
        $this->withoutDefer();
        $this->app->instance(HostResolver::class, new class extends HostResolver
        {
            public function addresses(string $host): array
            {
                return ['hooks.example.com' => ['93.184.216.34'], 'intranet.example.com' => ['10.0.0.5']][$host] ?? [];
            }
        });
        config(['services.twilio' => ['sid' => 'AC123', 'token' => 'secret', 'from' => '+447700900000']]);
    }

    private function admin(): User
    {
        return User::factory()->withPermissions('email_settings.view', 'email_settings.edit')->create();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function settings(array $overrides = []): array
    {
        return $overrides + [
            'from_name' => 'Fort Vale', 'from_address' => 'noreply@fortvale.test',
            'urgent_url' => self::WEBHOOK, 'urgent_format' => 'teams',
            'urgent_numbers' => '+447700900123, +447700900456',
            'urgent_events' => ['sos', 'alarm', 'incident'],
        ];
    }

    public function test_an_admin_sets_up_the_channel_and_numbers_and_the_webhook_stays_secret(): void
    {
        $this->actingAs($this->admin())->put(route('email-settings.update'), $this->settings())->assertSessionHasNoErrors();

        $this->assertSame(self::WEBHOOK, UrgentAlerts::settings()['url']);
        $this->assertStringNotContainsString('hooks.example.com', json_encode(AppSetting::get('alerts.urgent')));
        $this->get(route('email-settings.edit'))->assertOk()->assertDontSee('abc123')->assertSee('+447700900123, +447700900456');

        // A blank box keeps the saved address.
        $this->put(route('email-settings.update'), $this->settings(['urgent_url' => '']))->assertSessionHasNoErrors();
        $this->assertSame(self::WEBHOOK, UrgentAlerts::settings()['url']);

        $this->put(route('email-settings.update'), $this->settings(['urgent_url' => 'https://intranet.example.com/hook']))->assertSessionHasErrors('urgent_url');
        $this->put(route('email-settings.update'), $this->settings(['urgent_url' => 'http://hooks.example.com/hook']))->assertSessionHasErrors('urgent_url');
        $this->put(route('email-settings.update'), $this->settings(['urgent_numbers' => '07700 900123']))->assertSessionHasErrors('urgent_numbers');

        $this->put(route('email-settings.update'), $this->settings(['urgent_url' => '', 'urgent_url_clear' => '1']))->assertSessionHasNoErrors();
        $this->assertNull(UrgentAlerts::settings()['url']);
    }

    public function test_an_sos_goes_to_the_channel_and_by_text(): void
    {
        $this->actingAs($this->admin())->put(route('email-settings.update'), $this->settings());
        $sam = User::factory()->withPermissions('lone_working.view', 'lone_working.create')->create(['name' => 'Sam Okafor']);

        $this->actingAs($sam)->post(route('sos.store'), ['location' => 'Plant room'])->assertSessionHasNoErrors();

        Http::assertSent(fn (Request $request): bool => $request->url() === self::WEBHOOK
            && $request['attachments'][0]['content']['body'][0]['text'] === 'SOS: Sam Okafor needs help at Plant room.');
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'api.twilio.com/2010-04-01/Accounts/AC123/Messages.json')
            && $request['To'] === '+447700900456' && str_starts_with($request['Body'], 'SOS: Sam Okafor needs help at Plant room.'));
        Http::assertSentCount(3);
    }

    public function test_only_chosen_events_are_sent_and_incidents_keep_their_details_in(): void
    {
        $this->actingAs($this->admin())->put(route('email-settings.update'), $this->settings(['urgent_events' => ['incident'], 'urgent_format' => 'slack', 'urgent_numbers' => '']));
        $guard = User::factory()->withPermissions('alarms.view', 'alarms.create')->create();
        $building = Building::factory()->create(['name' => 'Warehouse B']);

        $this->actingAs($guard)->post(route('alarms.store'), ['building_id' => $building->id, 'activated_at' => now()->subHour()->format('Y-m-d H:i'), 'cause' => 'intruder']);
        Http::assertNothingSent();

        $reporter = User::factory()->create();
        $this->actingAs($reporter)->post(route('incidents.store'), ['title' => 'Low fall', 'type' => 'near_miss', 'severity' => 'low', 'occurred_at' => now()->subHour()->format('Y-m-d\TH:i'), 'description' => 'Fine.']);
        Http::assertNothingSent();

        $this->post(route('incidents.store'), ['title' => 'Forklift crushed a foot', 'type' => 'injury', 'severity' => 'critical', 'occurred_at' => now()->subHour()->format('Y-m-d\TH:i'), 'description' => 'Ambulance called.']);

        $incident = Incident::where('severity', 'critical')->sole();
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => str_starts_with($request['text'], "Critical incident #{$incident->id} reported.") && ! str_contains($request['text'], 'Forklift'));
    }
}
