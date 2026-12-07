<?php

namespace Tests\Feature;

use App\Models\CorrectiveAction;
use App\Models\Incident;
use App\Models\Risk;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CorrectiveActionTest extends TestCase
{
    use RefreshDatabase;

    public function test_actions_are_added_to_an_incident_and_done_by_their_owner(): void
    {
        $this->travelTo('2026-12-07 10:00:00');
        Tag::everyone()->update(['permissions' => []]);
        $investigator = User::factory()->withPermissions('incidents.view', 'incidents.view_all', 'incidents.edit')->create();
        $owner = User::factory()->withPermissions('incidents.view')->create(['name' => 'Tom Achebe']);
        $bystander = User::factory()->withPermissions('incidents.view')->create();
        $incident = Incident::factory()->create();

        $this->actingAs($investigator)->post(route('incidents.actions.store', $incident), ['title' => 'Fit a guard', 'owner_id' => $owner->id, 'due_on' => '2026-12-01'])->assertSessionHasErrors('due_on');
        $this->post(route('incidents.actions.store', $incident), ['title' => 'Fit a guard', 'owner_id' => $owner->id, 'due_on' => '2026-12-10'])->assertSessionHasNoErrors();
        $action = CorrectiveAction::sole();
        $this->get(route('incidents.show', $incident))->assertSee('Fit a guard')->assertSee('Due 10 Dec 2026');

        $this->actingAs($bystander)->post(route('incidents.actions.store', $incident), ['title' => 'Mine', 'owner_id' => $bystander->id, 'due_on' => '2026-12-10'])->assertForbidden();
        $this->post(route('corrective-actions.done', $action), ['done_note' => 'Nope'])->assertForbidden();
        $this->get(route('corrective-actions.index'))->assertForbidden();

        $this->travelTo('2026-12-12 10:00:00');
        $this->actingAs($owner)->get(route('corrective-actions.index'))->assertSee('Fit a guard')->assertSee('Overdue 10 Dec 2026');
        $this->post(route('corrective-actions.done', $action), ['done_note' => ''])->assertSessionHasErrors(['done_note' => 'Say what was done.']);
        $this->post(route('corrective-actions.done', $action), ['done_note' => 'Guard fitted'])->assertSessionHas('status', 'Done: Fit a guard');
        $this->post(route('corrective-actions.done', $action), ['done_note' => 'Again'])->assertForbidden();
        $this->delete(route('corrective-actions.destroy', $action))->assertForbidden();

        $this->actingAs($investigator)->get(route('corrective-actions.index', ['tab' => 'done']))->assertSee('Guard fitted')->assertSee('Tom Achebe');
        $this->get(route('corrective-actions.index', ['tab' => 'overdue']))->assertDontSee('Fit a guard');
    }

    public function test_risk_actions_are_kept_to_people_who_see_risks(): void
    {
        Tag::everyone()->update(['permissions' => []]);
        $riskManager = User::factory()->withPermissions('risks.view', 'risks.edit')->create();
        $investigator = User::factory()->withPermissions('incidents.view', 'incidents.view_all')->create();
        $risk = Risk::factory()->create();

        $this->actingAs($riskManager)->post(route('risks.actions.store', $risk), ['title' => 'Add a second fire exit', 'owner_id' => $riskManager->id, 'due_on' => today()->addMonth()->toDateString()])->assertSessionHasNoErrors();
        $this->get(route('risks.show', $risk))->assertSee('Add a second fire exit');
        $this->get(route('corrective-actions.index', ['tab' => 'open']))->assertSee('Add a second fire exit');

        $this->actingAs($investigator)->get(route('corrective-actions.index', ['tab' => 'open']))->assertOk()->assertDontSee('Add a second fire exit');
    }
}
