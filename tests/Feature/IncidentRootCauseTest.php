<?php

namespace Tests\Feature;

use App\Models\Incident;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IncidentRootCauseTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_investigator_works_out_the_root_cause_and_the_reporter_reads_it(): void
    {
        $investigator = User::factory()->withPermissions('incidents.view', 'incidents.view_all', 'incidents.edit')->create();
        $reporter = User::factory()->create();
        $incident = Incident::factory()->create(['title' => 'Hand cut on slicer', 'reported_by_id' => $reporter->id]);

        $this->actingAs($investigator)->get(route('incidents.show', $incident))->assertOk()->assertSee('Why did “Hand cut on slicer” happen?');
        $this->put(route('incidents.root-cause.update', $incident), [
            'whys' => ['The guard was off', ' It wasn’t refitted after cleaning ', '', 'No check after cleaning'],
            'fishbone' => ['methods' => 'Cleaning procedure skips the guard', 'unknown' => 'ignored'],
            'root_cause' => 'No check that the guard was refitted after cleaning',
        ])->assertRedirect(route('incidents.show', $incident).'#root-cause')->assertSessionHas('status', 'Root-cause analysis saved.');

        $analysis = $incident->fresh()->rootCause();
        $this->assertSame(['The guard was off', 'It wasn’t refitted after cleaning', '', 'No check after cleaning', ''], $analysis['whys']);
        $this->assertSame('Cleaning procedure skips the guard', $analysis['fishbone']['methods']);
        $this->assertArrayNotHasKey('unknown', $analysis['fishbone']);
        $this->assertSame('updated the root-cause analysis', $incident->notes()->sole()->change);

        $this->put(route('incidents.root-cause.update', $incident), [
            'whys' => $analysis['whys'], 'fishbone' => $analysis['fishbone'], 'root_cause' => $analysis['root_cause'],
        ])->assertSessionHas('status', 'Nothing changed.');

        $this->actingAs($reporter)->get(route('incidents.show', $incident))->assertOk()
            ->assertSee('No check that the guard was refitted after cleaning')->assertSee('Methods and procedures')->assertDontSee('Save root cause');
        $this->put(route('incidents.root-cause.update', $incident), ['root_cause' => 'x'])->assertForbidden();
    }
}
