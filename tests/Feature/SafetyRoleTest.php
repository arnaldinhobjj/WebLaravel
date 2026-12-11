<?php

namespace Tests\Feature;

use App\Models\Building;
use App\Models\LeaveRequest;
use App\Models\SafetyRole;
use App\Models\TrainingCourse;
use App\Models\TrainingRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class SafetyRoleTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_in_date_holders_who_are_in_today_count_as_cover(): void
    {
        $this->travelTo('2026-12-10 09:00:00');
        $buildingC = Building::factory()->create(['name' => 'Building C']);
        $firstAid = TrainingCourse::create(['name' => 'First aid', 'valid_for_months' => 36]);
        $alex = User::factory()->create(['name' => 'Alex Morgan']);
        $helena = User::factory()->create(['name' => 'Helena Brandt']);
        $derek = User::factory()->create(['name' => 'Derek Lamar']);
        foreach ([[$alex, '2026-01-10'], [$helena, '2023-12-20'], [$derek, '2023-01-01']] as [$person, $completedOn]) {
            TrainingRecord::create(['user_id' => $person->id, 'training_course_id' => $firstAid->id, 'completed_on' => $completedOn, 'expires_on' => $firstAid->expiryFor(Carbon::parse($completedOn))]);
        }

        $this->actingAs(User::factory()->withPermissions('safety_roles.view', 'safety_roles.edit')->create());
        $this->post(route('safety-roles.roles.store'), ['name' => 'First aider', 'training_course_id' => $firstAid->id])
            ->assertSessionHas('status', 'Added the First aider role. Name who holds it in each building.');
        $role = SafetyRole::sole();
        $this->post(route('safety-roles.targets.store'), ['safety_role_id' => $role->id, 'building_id' => $buildingC->id, 'needed' => 2])
            ->assertSessionHas('status', 'Building C needs 2 × First aider.');
        foreach ([$alex, $helena, $derek] as $person) {
            $this->post(route('safety-roles.holders.store'), ['safety_role_id' => $role->id, 'user_id' => $person->id, 'building_id' => $buildingC->id]);
        }
        $this->post(route('safety-roles.holders.store'), ['safety_role_id' => $role->id, 'user_id' => $alex->id, 'building_id' => $buildingC->id])
            ->assertSessionHas('status', 'Alex Morgan already holds that role there.');

        // Alex in date, Helena's runs out on 20 Dec, Derek's expired: 2 of 2.
        $this->get(route('safety-roles.index'))->assertOk()
            ->assertSee('2 of 2')
            ->assertSee('Certificate runs out 20 Dec 2026')
            ->assertSee('Certificate expired 1 Jan 2026');

        // Alex on leave today leaves the building short.
        LeaveRequest::create(['user_id' => $alex->id, 'type' => 'annual', 'starts_on' => '2026-12-09', 'ends_on' => '2026-12-11', 'days' => 3, 'status' => 'approved']);
        $this->get(route('safety-roles.index'))->assertOk()->assertSee('1 of 2 · short')->assertSee('On leave today');

        $this->travelTo('2026-12-21 09:00:00');
        $this->get(route('safety-roles.index'))->assertOk()->assertSee('1 of 2 · short', false);
    }

    public function test_everyone_sees_the_roles_but_only_editors_change_them(): void
    {
        $building = Building::factory()->create();
        $role = SafetyRole::create(['name' => 'Fire marshal']);
        $holder = $role->holders()->create(['user_id' => User::factory()->create(['name' => 'Tom Achebe'])->id, 'building_id' => $building->id]);

        $this->actingAs(User::factory()->create());
        $this->get(route('safety-roles.index'))->assertOk()->assertSee('Tom Achebe')->assertDontSee('Name a role holder');
        $this->delete(route('safety-roles.holders.destroy', $holder))->assertForbidden();
        $this->post(route('safety-roles.targets.store'), ['safety_role_id' => $role->id, 'building_id' => $building->id, 'needed' => 1])->assertForbidden();
        $this->assertSame(1, $role->holders()->count());
    }
}
