<?php

namespace Tests\Feature;

use App\Models\Risk;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RiskTest extends TestCase
{
    use RefreshDatabase;

    public function test_risks_are_scored_listed_worst_first_and_reviewed(): void
    {
        $this->travelTo('2026-12-04 10:00:00');
        $manager = User::factory()->withPermissions('risks.view', 'risks.create', 'risks.edit')->create(['name' => 'Alex Morgan']);

        $this->actingAs($manager)->post(route('risks.store'), [
            'title' => 'Forklift strikes a pedestrian', 'category' => 'safety', 'likelihood' => 3, 'impact' => 5, 'owner_id' => $manager->id, 'review_on' => '2026-12-01',
        ])->assertSessionHas('status', 'Added the risk, scored 15.');
        $forklift = Risk::sole();
        $this->post(route('risks.store'), ['title' => 'x', 'category' => 'safety', 'likelihood' => 6, 'impact' => 1])->assertSessionHasErrors('likelihood');
        Risk::factory()->create(['title' => 'Gate camera offline', 'category' => 'security', 'likelihood' => 2, 'impact' => 2]);
        Risk::factory()->create(['title' => 'Old supplier dispute', 'likelihood' => 5, 'impact' => 5, 'status' => 'closed']);

        $this->get(route('risks.index'))->assertSeeInOrder(['Forklift strikes a pedestrian', 'Gate camera offline'])->assertDontSee('Old supplier dispute')
            ->assertSee('15 · High')->assertSee('4 · Low')->assertSee('1 due for review.');
        $this->get(route('risks.index', ['cell' => '2x2']))->assertSee('Gate camera offline')->assertDontSee('Forklift strikes a pedestrian');
        $this->get(route('risks.index', ['tab' => 'review']))->assertSee('Forklift strikes a pedestrian')->assertDontSee('Gate camera offline');
        $this->get(route('risks.index', ['tab' => 'closed']))->assertSee('Old supplier dispute');

        $this->post(route('risks.review', $forklift), ['likelihood' => 2, 'impact' => 5, 'note' => 'Barriers fitted in aisle 4', 'review_on' => '2026-12-04'])->assertSessionHasErrors('review_on');
        $this->post(route('risks.review', $forklift), ['likelihood' => 2, 'impact' => 5, 'note' => 'Barriers fitted in aisle 4', 'review_on' => '2027-03-01'])
            ->assertSessionHas('status', 'Reviewed; the score went from 15 to 10.');
        $this->assertSame([2, '2027-03-01'], [$forklift->fresh()->likelihood, $forklift->fresh()->review_on->toDateString()]);
        $this->get(route('risks.show', $forklift))->assertSee('Barriers fitted in aisle 4')->assertDontSee('A review was due');

        $this->post(route('risks.close', $forklift))->assertSessionHas('status', 'Closed the risk.');
        $this->post(route('risks.review', $forklift), ['likelihood' => 1, 'impact' => 1])->assertForbidden();

        Tag::everyone()->update(['permissions' => []]);
        $this->actingAs(User::factory()->create())->get(route('risks.index'))->assertForbidden();
        $this->actingAs(User::factory()->withPermissions('risks.view')->create())->post(route('risks.close', $forklift))->assertForbidden();
    }

    public function test_a_risk_due_for_review_today_is_on_the_review_tab(): void
    {
        $this->travelTo('2026-12-04 10:00:00');
        $manager = User::factory()->withPermissions('risks.view')->create();
        Risk::factory()->create(['title' => 'Due today', 'review_on' => '2026-12-04']);
        Risk::factory()->create(['title' => 'Due tomorrow', 'review_on' => '2026-12-05']);

        $this->actingAs($manager)->get(route('risks.index', ['tab' => 'review']))->assertSee('Due today')->assertDontSee('Due tomorrow');
    }
}
