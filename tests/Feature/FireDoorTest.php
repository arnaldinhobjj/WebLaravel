<?php

namespace Tests\Feature;

use App\Models\FireDoor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FireDoorTest extends TestCase
{
    use RefreshDatabase;

    public function test_doors_are_inspected_against_the_checklist(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $this->actingAs(User::factory()->withPermissions('fire_safety.view', 'fire_safety.edit')->create());
        $all = array_keys(FireDoor::CHECKS);

        $this->post(route('fire-doors.store'), ['reference' => 'fd-01', 'location' => 'Stair 1, first floor', 'rating' => 'FD30', 'inspect_months' => 3])
            ->assertSessionHas('status', 'Added FD-01. Inspect it to start its record.');
        $door = FireDoor::sole();
        $this->assertSame('never', $door->status());

        $without = array_values(array_diff($all, ['closes', 'not_propped']));
        $this->post(route('fire-doors.inspections.store', $door), ['inspected_on' => '2026-12-10', 'ok' => $without])
            ->assertSessionHasErrors(['notes' => 'Say what needs fixing.'], errorBag: 'inspection');
        $this->post(route('fire-doors.inspections.store', $door), ['inspected_on' => '2026-12-10', 'ok' => $without, 'notes' => 'Closer broken; was wedged open'])
            ->assertSessionHas('status', 'FD-01 failed on 2 checks. Get it repaired, then inspect it again.');
        $this->assertSame('failed', $door->refresh()->status());
        $this->assertSame(['closes', 'not_propped'], $door->lastInspection->faults);
        $this->get(route('fire-doors.show', $door))->assertSee('This door failed its last inspection')
            ->assertSee('Closes fully and latches from any angle')->assertSee('Closer broken; was wedged open');

        $this->post(route('fire-doors.inspections.store', $door), ['inspected_on' => '2026-12-10', 'ok' => $all])
            ->assertSessionHas('status', 'Inspection recorded. Next due 10 Mar 2027.');
        $this->assertSame('ok', $door->refresh()->status());
        $this->get(route('fire-doors.index'))->assertSee('Every fire door is inspected and in date.');

        $this->travelTo('2027-03-01 09:00:00');
        $this->assertSame('due', $door->refresh()->status());
        $this->travelTo('2027-03-11 09:00:00');
        $this->assertSame('overdue', $door->refresh()->status());
        $this->get(route('fire-doors.index'))->assertSee('Inspection overdue since 10 Mar 2027');
    }

    public function test_viewers_cannot_inspect(): void
    {
        $door = FireDoor::create(['reference' => 'FD-01', 'location' => 'Stair 1', 'rating' => 'FD30', 'inspect_months' => 6]);

        $this->actingAs(User::factory()->withPermissions('fire_safety.view')->create())->get(route('fire-doors.show', $door))->assertOk()->assertDontSee('Record an inspection');
        $this->post(route('fire-doors.inspections.store', $door), ['inspected_on' => today()->toDateString(), 'ok' => array_keys(FireDoor::CHECKS)])->assertForbidden();
    }

    public function test_an_inspection_with_nothing_ticked_stays_unticked_after_a_failed_save(): void
    {
        $door = FireDoor::create(['reference' => 'FD-01', 'location' => 'Stair 1', 'rating' => 'FD30', 'inspect_months' => 6]);
        $this->actingAs(User::factory()->withPermissions('fire_safety.view', 'fire_safety.edit')->create());
        $first = array_key_first(FireDoor::CHECKS);
        $this->get(route('fire-doors.show', $door))->assertSee('value="'.$first.'" checked', false);

        $page = $this->from(route('fire-doors.show', $door))->followingRedirects()->post(route('fire-doors.inspections.store', $door), ['inspected_on' => today()->toDateString()])
            ->assertSee('Say what needs fixing.');
        foreach (array_keys(FireDoor::CHECKS) as $check) {
            $page->assertSee('value="'.$check.'"', false)->assertDontSee('value="'.$check.'" checked', false);
        }
    }
}
