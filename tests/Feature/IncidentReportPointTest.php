<?php

namespace Tests\Feature;

use App\Models\Building;
use App\Models\Incident;
use App\Models\IncidentReportPoint;
use App\Models\User;
use App\Notifications\DueDateReminder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class IncidentReportPointTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_manager_puts_up_a_poster_and_anyone_reports_a_near_miss_anonymously(): void
    {
        Notification::fake();
        $investigator = User::factory()->withPermissions('incidents.view', 'incidents.view_all', 'incidents.edit')->create();
        $bystander = User::factory()->withPermissions('incidents.view')->create();
        $building = Building::factory()->create();

        $this->actingAs($investigator)->post(route('incidents.posters.store'), ['name' => ' Loading bay ', 'building_id' => $building->id])
            ->assertSessionHas('status', 'Poster made. Print it and put it up.');
        $point = IncidentReportPoint::sole();
        $this->assertSame('Loading bay', $point->name);
        $this->assertNotSame($point->token, $point->getRawOriginal('token'));
        $this->get(route('incidents.posters.show', $point))->assertOk()->assertSee($point->link(), false);
        $link = $point->link();

        auth()->logout();
        $this->get($link)->assertOk()->assertSee('At Loading bay');
        $this->post(route('report.submit', $point->token), [
            'type' => 'near_miss', 'title' => 'Pallet nearly fell', 'description' => 'Top rack wobbles',
            'where' => 'Aisle 4', 'occurred_at' => now()->subHour()->format('Y-m-d\TH:i'),
        ])->assertRedirect(route('report.show', $point->token))->assertSessionHas('status', 'Thank you. Your report has been sent to the safety team.');

        $incident = Incident::sole();
        $this->assertSame(['Pallet nearly fell', 'near_miss', 'low', 'open', 'Loading bay · Aisle 4', $building->id, null], [
            $incident->title, $incident->type, $incident->severity, $incident->status, $incident->location, $incident->building_id, $incident->reported_by_id,
        ]);
        $this->assertSame('reported this anonymously from the QR poster at Loading bay', $incident->notes()->sole()->change);
        Notification::assertSentTo($investigator, DueDateReminder::class);
        Notification::assertNotSentTo($bystander, DueDateReminder::class);
    }

    public function test_bots_unknown_links_and_removed_posters_get_nowhere(): void
    {
        $point = IncidentReportPoint::createPoster('Canteen', null);
        $token = $point->token;

        $this->post(route('report.submit', $token), [
            'type' => 'fire', 'title' => 'Spam', 'description' => 'Spam', 'occurred_at' => now()->format('Y-m-d\TH:i'), 'website' => 'https://spam.example',
        ])->assertRedirect(route('report.show', $token));
        $this->assertSame(0, Incident::count());

        $this->post(route('report.submit', $token), ['type' => 'injury', 'title' => 'x', 'description' => 'x', 'occurred_at' => now()->subYear()->toDateString()])
            ->assertSessionHasErrors(['type', 'occurred_at']);

        $this->get(route('report.show', str_repeat('a', 32)))->assertNotFound();

        $manager = User::factory()->withPermissions('incidents.view', 'incidents.view_all', 'incidents.edit')->create();
        $this->actingAs($manager)->delete(route('incidents.posters.destroy', $point))->assertRedirect(route('incidents.posters'));
        auth()->logout();
        $this->get(route('report.show', $token))->assertNotFound();
    }

    public function test_only_people_who_handle_incidents_manage_posters(): void
    {
        $point = IncidentReportPoint::createPoster('Canteen', null);
        $this->actingAs(User::factory()->withPermissions('incidents.view')->create());

        $this->get(route('incidents.posters'))->assertForbidden();
        $this->post(route('incidents.posters.store'), ['name' => 'Yard'])->assertForbidden();
        $this->get(route('incidents.posters.show', $point))->assertForbidden();
        $this->delete(route('incidents.posters.destroy', $point))->assertForbidden();
    }
}
