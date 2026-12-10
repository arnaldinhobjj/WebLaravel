<?php

namespace Tests\Feature;

use App\Models\ContinuityPlan;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContinuityPlanTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_plan_is_written_and_tested_on_a_cycle(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $officer = User::factory()->withPermissions('continuity.view', 'continuity.create', 'continuity.edit')->create();
        $tom = User::factory()->withPermissions('continuity.view')->create(['name' => 'Tom Achebe']);
        $reader = User::factory()->withPermissions('continuity.view')->create();

        $this->actingAs($officer)->post(route('continuity.store'), ['title' => '', 'scenario' => '', 'recovery_hours' => 24, 'first_steps' => '', 'test_every_months' => 12])
            ->assertSessionHasErrors(['title' => 'Name the plan, e.g. “Loss of the main warehouse”.', 'scenario' => 'Say what has happened when this plan is used.', 'first_steps' => 'Say what to do first.']);
        $this->post(route('continuity.store'), [
            'title' => 'Loss of IT systems', 'scenario' => 'The network or the main systems are down for more than an hour.', 'owner_id' => $tom->id, 'recovery_hours' => 8,
            'first_steps' => "Call Brightline IT.\nSwitch dispatch to the paper run sheets.", 'contacts' => 'Brightline IT 0161 496 0000', 'test_every_months' => 6,
        ])->assertSessionHas('status', 'Plan saved. Test it to make sure it works.');
        $plan = ContinuityPlan::sole();

        $this->get(route('continuity.index'))->assertOk()->assertSeeInOrder(['Tests due', '1', 'Loss of IT systems', 'Tom Achebe', '8 hours', 'Never', '10 Dec 2026']);
        $this->get(route('continuity.show', $plan))->assertSeeInOrder(['Back working within 8 hours', 'Call Brightline IT.<br />', 'Switch dispatch to the paper run sheets.', 'Brightline IT 0161 496 0000'], false);

        $this->actingAs($reader)->post(route('continuity.test', $plan), ['tested_on' => '2026-12-09', 'kind' => 'desk', 'result' => 'passed', 'notes' => 'x'])->assertForbidden();
        $this->actingAs($tom)->post(route('continuity.test', $plan), ['tested_on' => '2026-12-09', 'kind' => 'live', 'result' => 'issues', 'recovered_in_hours' => 11, 'notes' => ''])
            ->assertSessionHasErrors(['notes' => 'Say what was tested and who took part.', 'lessons' => 'Say what has to change in the plan.'], errorBag: 'test');
        $this->post(route('continuity.test', $plan), ['tested_on' => '2026-12-09', 'kind' => 'live', 'result' => 'issues', 'recovered_in_hours' => 11, 'notes' => 'Pulled the main switch for the morning with dispatch and IT.', 'lessons' => 'Print the run sheets weekly, not on the day.'])
            ->assertSessionHas('status', 'Test recorded. Next one due by 9 Jun 2027. Recovery took longer than the plan allows.');

        $this->get(route('continuity.index'))->assertSeeInOrder(['Tests due', '0', 'Last test had issues', '1', 'Loss of IT systems', 'Worked, with issues', 'Live test, 9 Dec 2026', '9 Jun 2027']);
        $this->actingAs($reader)->get(route('continuity.show', $plan))->assertSeeInOrder(['9 Dec 2026', 'Live test', 'Worked, with issues', 'back in 11 hours', 'Pulled the main switch', 'Change: Print the run sheets weekly', 'Tom Achebe']);
        $this->get(route('continuity.edit', $plan))->assertForbidden();

        $this->actingAs($officer)->put(route('continuity.update', $plan), ['title' => 'Loss of IT systems', 'scenario' => 'Down for more than an hour.', 'recovery_hours' => 72, 'first_steps' => 'Call Brightline IT.', 'test_every_months' => 12])->assertSessionHas('status', 'Saved.');
        $this->get(route('continuity.show', $plan))->assertSee('Back working within 3 days');
    }

    public function test_plans_need_permission_to_read_and_write(): void
    {
        Tag::everyone()->update(['permissions' => []]);

        $this->actingAs(User::factory()->create())->get(route('continuity.index'))->assertForbidden();
        $this->actingAs(User::factory()->withPermissions('continuity.view')->create())->get(route('continuity.index'))->assertOk()->assertDontSee('Write a plan');
        $this->get(route('continuity.create'))->assertForbidden();
    }
}
