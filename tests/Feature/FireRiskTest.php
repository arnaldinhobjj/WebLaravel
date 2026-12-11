<?php

namespace Tests\Feature;

use App\Models\Building;
use App\Models\FireRiskAction;
use App\Models\FireRiskAssessment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FireRiskTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_building_has_an_assessment_in_force_with_its_review_date_and_actions(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $warehouse = Building::factory()->create(['name' => 'Warehouse B']);
        Building::factory()->create(['name' => 'Radiation lab']);
        $this->actingAs(User::factory()->withPermissions('fire_safety.view', 'fire_safety.edit')->create());

        $this->get(route('fire-risk.index'))->assertOk()->assertSee('No assessment');

        $this->post(route('fire-risk.store'), ['building_id' => $warehouse->id, 'assessed_on' => '2026-12-11', 'assessor' => 'Kim Shaw, Safe Fire Ltd', 'risk_level' => 'moderate', 'review_months' => 12])
            ->assertSessionHasErrors(['assessed_on' => 'The assessment can’t be in the future.'], errorBag: 'assessment');
        $this->post(route('fire-risk.store'), ['building_id' => $warehouse->id, 'assessed_on' => '2025-11-20', 'assessor' => 'Kim Shaw', 'risk_level' => 'tolerable', 'review_months' => 12]);
        $this->post(route('fire-risk.store'), ['building_id' => $warehouse->id, 'assessed_on' => '2026-12-01', 'assessor' => 'Kim Shaw, Safe Fire Ltd', 'risk_level' => 'moderate', 'review_months' => 12])
            ->assertSessionHas('status', 'Assessment recorded. Review it by 1 Dec 2027. Add the actions it found below.');
        $current = FireRiskAssessment::latest('assessed_on')->first();

        $this->post(route('fire-risk.actions.store', $current), ['description' => 'Fire exit in goods in blocked by pallets', 'priority' => 'high'])->assertSessionHas('status', 'Action added.');
        $this->post(route('fire-risk.actions.store', $current), ['description' => 'Replace damaged door closer', 'priority' => 'medium', 'due_on' => '2026-11-01'])
            ->assertSessionHasErrors(['due_on' => 'It can’t be due before the assessment.'], errorBag: 'action');
        $this->post(route('fire-risk.actions.store', $current), ['description' => 'Replace damaged door closer', 'priority' => 'medium']);
        $blocked = FireRiskAction::where('priority', 'high')->sole();
        $this->assertSame('2026-12-08', $blocked->due_on->toDateString());
        $this->assertTrue($blocked->isOverdue());

        $this->get(route('fire-risk.index'))->assertSee('Moderate risk')->assertSee('Review by 1 Dec 2027')->assertSee('1 overdue');
        $this->get(route('fire-risk.show', $current))->assertSee('Overdue since 8 Dec 2026')->assertSee('20 Nov 2025');

        $this->post(route('fire-risk.actions.done', [$current, $blocked]), ['note' => 'Pallets moved, floor marked'])->assertSessionHas('status', 'Action marked done.');
        $this->post(route('fire-risk.actions.done', [$current, $blocked]))->assertSessionHas('status', 'That action was already done.');
        $this->assertSame('Pallets moved, floor marked', $blocked->refresh()->note);
        $this->assertSame(0, $current->refresh()->overdueActionCount());

        $older = FireRiskAssessment::oldest('assessed_on')->first();
        $this->get(route('fire-risk.show', $older))->assertSee('Superseded');
        $this->post(route('fire-risk.actions.done', [$older, $blocked]))->assertNotFound();

        $this->travelTo('2027-11-10 09:00:00');
        $this->assertSame('due', $current->reviewStatus());
        $this->travelTo('2027-12-02 09:00:00');
        $this->assertSame('overdue', $current->reviewStatus());
        $this->get(route('fire-risk.index'))->assertSee('Review overdue since 1 Dec 2027');
    }

    public function test_viewers_see_assessments_but_cannot_record_them(): void
    {
        $building = Building::factory()->create();
        $assessment = FireRiskAssessment::create(['building_id' => $building->id, 'assessed_on' => today(), 'assessor' => 'Kim Shaw', 'risk_level' => 'tolerable', 'review_months' => 12]);

        $this->actingAs(User::factory()->withPermissions('fire_safety.view')->create());
        $this->get(route('fire-risk.index'))->assertOk()->assertDontSee('Record an assessment');
        $this->get(route('fire-risk.show', $assessment))->assertOk()->assertDontSee('Add an action');
        $this->post(route('fire-risk.store'), ['building_id' => $building->id, 'assessed_on' => today()->toDateString(), 'assessor' => 'Me', 'risk_level' => 'trivial', 'review_months' => 12])->assertForbidden();
        $this->post(route('fire-risk.actions.store', $assessment), ['description' => 'Something', 'priority' => 'low'])->assertForbidden();
    }

    public function test_actions_an_earlier_assessment_left_open_stay_open_after_a_reassessment(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $warehouse = Building::factory()->create(['name' => 'Warehouse B']);
        $this->actingAs(User::factory()->withPermissions('fire_safety.view', 'fire_safety.edit')->create());
        $older = FireRiskAssessment::create(['building_id' => $warehouse->id, 'assessed_on' => '2025-12-01', 'assessor' => 'Kim Shaw', 'risk_level' => 'moderate', 'review_months' => 12]);
        $closer = $older->actions()->create(['description' => 'Replace damaged door closer', 'priority' => 'medium', 'due_on' => '2026-11-01']);
        $older->actions()->create(['description' => 'Clear the exit route', 'priority' => 'high', 'due_on' => '2025-12-08', 'done_on' => '2025-12-05']);
        $current = FireRiskAssessment::create(['building_id' => $warehouse->id, 'assessed_on' => '2026-12-01', 'assessor' => 'Kim Shaw', 'risk_level' => 'tolerable', 'review_months' => 12]);

        $this->assertSame(1, FireRiskAssessment::currentByBuilding()->sole()->overdueActionCount());
        $this->get(route('fire-risk.index'))->assertOk()->assertSeeInOrder(['Actions overdue', '1', 'Warehouse B', '1 overdue']);
        $this->get(route('fire-risk.show', $current))->assertOk()
            ->assertSeeInOrder(['Still open from earlier assessments', 'Replace damaged door closer', 'Overdue since 1 Nov 2026', '1 Dec 2025'])
            ->assertDontSee('Clear the exit route');

        $this->post(route('fire-risk.actions.done', [$older, $closer]), ['from' => $current->id])
            ->assertRedirect(route('fire-risk.show', $current))->assertSessionHas('status', 'Action marked done.');
        $this->assertSame(0, FireRiskAssessment::currentByBuilding()->sole()->overdueActionCount());
        $this->get(route('fire-risk.show', $current))->assertDontSee('Still open from earlier assessments');
    }
}
