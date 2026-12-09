<?php

namespace Tests\Feature;

use App\Models\PestSighting;
use App\Models\PestVisit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PestControlTest extends TestCase
{
    use RefreshDatabase;

    public function test_anyone_reports_sightings_and_facilities_close_them_with_visits(): void
    {
        $this->travelTo('2026-12-09 09:00:00');
        $reporter = User::factory()->withPermissions('pests.view', 'pests.create')->create(['name' => 'Derek Lamar']);
        $facilities = User::factory()->withPermissions('pests.view', 'pests.create', 'pests.edit')->create();

        $this->actingAs($reporter)->post(route('pests.sightings.store'), ['pest' => 'rodents', 'location' => 'Canteen, behind the fridge'])->assertSessionHas('status');
        $this->post(route('pests.sightings.store'), ['pest' => 'wasps', 'location' => 'Loading bay eaves', 'note' => 'Nest by door 3']);
        $this->post(route('pests.sightings.store'), ['pest' => 'insects', 'location' => 'Bin store']);
        $this->post(route('pests.sightings.store'), ['pest' => 'dragons', 'location' => 'Roof'])->assertSessionHasErrors('pest', errorBag: 'sighting');
        [$rats, $wasps, $insects] = PestSighting::orderBy('id')->get()->all();

        $this->get(route('pests.index'))->assertOk()->assertSee('Rats or mice')->assertSee('Derek Lamar')->assertDontSee('Log a contractor visit');
        $this->post(route('pests.sightings.resolve', $rats), ['resolution' => 'Done'])->assertForbidden();
        $this->post(route('pests.visits.store'), ['visited_on' => '2026-12-09', 'contractor' => 'Rentokil'])->assertForbidden();

        $this->actingAs($facilities)->post(route('pests.sightings.resolve', $insects), ['resolution' => ''])->assertSessionHasErrors(['resolution' => 'Say what was done.']);
        $this->post(route('pests.sightings.resolve', $insects), ['resolution' => 'Bins cleaned'])->assertSessionHas('status', 'Sighting closed.');
        $this->post(route('pests.sightings.resolve', $insects), ['resolution' => 'Again'])->assertSessionHas('status', 'That sighting was already closed.');

        $this->post(route('pests.visits.store'), ['visited_on' => '2026-12-09', 'contractor' => 'Northgate Pest Services', 'next_visit_on' => '2026-12-01'])
            ->assertSessionHasErrors(['next_visit_on' => 'The next visit has to be after this one.'], errorBag: 'visit');
        $this->post(route('pests.visits.store'), [
            'visited_on' => '2026-12-09', 'contractor' => 'Northgate Pest Services', 'findings' => 'Bait boxes topped up',
            'next_visit_on' => '2027-01-13', 'sightings' => [$rats->id, $insects->id],
        ])->assertSessionHas('status', 'Visit logged. Closed 1 sighting.');

        $visit = PestVisit::sole();
        $this->assertSame($visit->id, $rats->fresh()->pest_visit_id);
        $this->assertSame('Bins cleaned', $insects->fresh()->resolution);
        $this->assertNull($wasps->fresh()->resolved_at);
        $this->assertSame('2027-01-13', PestVisit::nextDueOn()->toDateString());
        $this->get(route('pests.index'))->assertOk()->assertSee('13 Jan 2027')->assertSee('Closed 1 sighting');
    }
}
