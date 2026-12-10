<?php

namespace Tests\Feature;

use App\Models\RightToWorkCheck;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RightToWorkTest extends TestCase
{
    use RefreshDatabase;

    public function test_time_limited_permission_needs_a_follow_up_before_it_runs_out(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $priya = User::factory()->create(['name' => 'Priya Natarajan']);
        $this->actingAs(User::factory()->withPermissions('right_to_work.view', 'right_to_work.edit')->create(['name' => 'Alex Morgan']));
        $this->get(route('right-to-work.index'))->assertOk()->assertSeeInOrder(['Priya Natarajan', 'No check on file']);

        $this->post(route('right-to-work.store', $priya), ['checked_on' => '2026-01-10', 'method' => 'online', 'document' => 'evisa', 'permission' => 'time_limited'])
            ->assertSessionHasErrors(['expires_on' => 'Give the date their permission to work runs out.'], errorBag: 'check');
        $this->post(route('right-to-work.store', $priya), ['checked_on' => '2026-01-10', 'method' => 'online', 'document' => 'evisa', 'permission' => 'unlimited', 'expires_on' => '2027-01-24'])
            ->assertSessionHasErrors(['expires_on' => 'Leave the end date blank for a permission with no time limit.'], errorBag: 'check');
        $this->post(route('right-to-work.store', $priya), ['checked_on' => '2026-01-10', 'method' => 'online', 'document' => 'evisa', 'permission' => 'time_limited', 'expires_on' => '2027-01-24'])
            ->assertSessionHas('status', 'Check recorded. Do a follow-up check before 24 Jan 2027.');
        $this->assertSame('due', RightToWorkCheck::sole()->status());
        $this->get(route('right-to-work.index'))->assertOk()->assertSee('Follow-up by 24 Jan 2027');

        $this->travelTo('2027-01-25 10:00:00');
        $this->get(route('right-to-work.show', $priya))->assertOk()->assertSee('Permission ran out 24 Jan 2027');

        $this->post(route('right-to-work.store', $priya), ['checked_on' => '2027-01-25', 'method' => 'online', 'document' => 'evisa', 'permission' => 'unlimited'])
            ->assertSessionHas('status', 'Check recorded. No follow-up needed.');
        $this->get(route('right-to-work.index'))->assertOk()->assertDontSee('Priya Natarajan');
        $this->get(route('right-to-work.index', ['tab' => 'all']))->assertOk()->assertSeeInOrder(['Priya Natarajan', 'No time limit']);
    }

    public function test_only_hr_can_see_right_to_work_checks(): void
    {
        $person = User::factory()->create();
        RightToWorkCheck::create(['user_id' => $person->id, 'checked_on' => '2026-01-10', 'method' => 'manual', 'document' => 'passport_uk']);

        $this->actingAs($person)->get(route('right-to-work.show', $person))->assertForbidden();
        $this->get(route('right-to-work.index'))->assertForbidden();
        $this->actingAs(User::factory()->withPermissions('right_to_work.view')->create())
            ->post(route('right-to-work.store', $person), ['checked_on' => '2026-12-01', 'method' => 'manual', 'document' => 'passport_uk', 'permission' => 'unlimited'])
            ->assertForbidden();
        $this->assertSame(1, RightToWorkCheck::count());
    }
}
