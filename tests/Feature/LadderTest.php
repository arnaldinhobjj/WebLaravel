<?php

namespace Tests\Feature;

use App\Models\Ladder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LadderTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_failed_ladder_is_out_of_use_until_it_passes_again(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $this->actingAs(User::factory()->withPermissions('ladders.view', 'ladders.edit')->create());
        $all = array_keys(Ladder::CHECKS);

        $this->post(route('ladders.store'), ['reference' => 'lad-02', 'kind' => 'extension', 'inspect_months' => 3])
            ->assertSessionHas('status', 'Added LAD-02. Inspect it before anyone uses it.');
        $ladder = Ladder::sole();
        $this->assertSame('never', $ladder->status());
        $this->assertFalse($ladder->isSafeToUse());

        $without = array_values(array_diff($all, ['feet']));
        $this->post(route('ladders.inspections.store', $ladder), ['inspected_on' => '2026-12-10', 'ok' => $without])
            ->assertSessionHasErrors(['notes' => 'Say what is wrong with it.'], errorBag: 'inspection');
        $this->post(route('ladders.inspections.store', $ladder), ['inspected_on' => '2026-12-10', 'ok' => $without, 'notes' => 'One foot missing'])
            ->assertSessionHas('status', 'LAD-02 failed. Label it “Do not use” and take it out of use until it is repaired or replaced.');
        $this->assertSame('failed', $ladder->refresh()->status());
        $this->assertFalse($ladder->isSafeToUse());
        $this->get(route('ladders.show', $ladder))->assertSee('Do not use this ladder.')
            ->assertSee('Feet present, not worn or damaged')->assertSee('One foot missing');
        $this->get(route('ladders.index'))->assertSee('Do not use · failed 10 Dec');

        $this->post(route('ladders.inspections.store', $ladder), ['inspected_on' => '2026-12-10', 'ok' => $all])
            ->assertSessionHas('status', 'Inspection recorded. Next due 10 Mar 2027.');
        $this->assertTrue($ladder->refresh()->isSafeToUse());
        $this->get(route('ladders.index'))->assertSee('Every ladder is inspected and in date.');

        $this->travelTo('2027-03-11 09:00:00');
        $this->assertSame('overdue', $ladder->refresh()->status());
        $this->assertFalse($ladder->isSafeToUse());
    }

    public function test_everyone_can_see_ladders_but_only_editors_inspect(): void
    {
        $ladder = Ladder::create(['reference' => 'LAD-01', 'kind' => 'stepladder', 'inspect_months' => 6]);

        $this->actingAs(User::factory()->withPermissions('ladders.view')->create())->get(route('ladders.show', $ladder))->assertOk()->assertDontSee('Record an inspection');
        $this->post(route('ladders.inspections.store', $ladder), ['inspected_on' => today()->toDateString(), 'ok' => array_keys(Ladder::CHECKS)])->assertForbidden();
    }

    public function test_an_inspection_with_nothing_ticked_stays_unticked_after_a_failed_save(): void
    {
        $ladder = Ladder::create(['reference' => 'LAD-01', 'kind' => 'stepladder', 'inspect_months' => 6]);
        $this->actingAs(User::factory()->withPermissions('ladders.view', 'ladders.edit')->create());
        $this->get(route('ladders.show', $ladder))->assertSee('value="stiles" checked', false);

        $page = $this->from(route('ladders.show', $ladder))->followingRedirects()->post(route('ladders.inspections.store', $ladder), ['inspected_on' => today()->toDateString()])
            ->assertSee('Say what is wrong with it.');
        foreach (array_keys(Ladder::CHECKS) as $check) {
            $page->assertSee('value="'.$check.'"', false)->assertDontSee('value="'.$check.'" checked', false);
        }
    }
}
