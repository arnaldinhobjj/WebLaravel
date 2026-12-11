<?php

namespace Tests\Feature;

use App\Models\HealthSurveillanceCheck;
use App\Models\HealthSurveillanceEnrolment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HealthSurveillanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_hr_enrol_people_and_record_checks_until_they_are_due_again(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $tom = User::factory()->create(['name' => 'Tom Achebe']);
        $this->actingAs(User::factory()->withPermissions('health_surveillance.view', 'health_surveillance.edit')->create());

        $this->post(route('health-surveillance.checks.store', $tom), ['kind' => 'hearing', 'checked_on' => '2026-12-10', 'outcome' => 'fit'])
            ->assertSessionHasErrors(['kind' => 'Enrol them for this check first.'], errorBag: 'check');
        $this->post(route('health-surveillance.enrolments.store'), ['user_id' => $tom->id, 'kind' => 'hearing', 'reason' => 'Works by the baler'])->assertRedirect(route('health-surveillance.show', $tom));
        $this->post(route('health-surveillance.enrolments.store'), ['user_id' => $tom->id, 'kind' => 'hearing'])
            ->assertSessionHasErrors(['kind' => 'They’re already enrolled for that check.'], errorBag: 'enrol');
        $this->get(route('health-surveillance.index'))->assertOk()->assertSeeInOrder(['Tom Achebe', 'Hearing (audiometry)', 'No check yet']);

        $this->post(route('health-surveillance.checks.store', $tom), ['kind' => 'hearing', 'checked_on' => '2026-12-10', 'outcome' => 'refer'])
            ->assertSessionHasErrors(['notes' => 'Say what the restrictions are or why they were referred.'], errorBag: 'check');
        $this->post(route('health-surveillance.checks.store', $tom), ['kind' => 'hearing', 'checked_on' => '2026-12-10', 'outcome' => 'refer', 'notes' => 'Dip at 4kHz; referred.'])
            ->assertSessionHas('status', 'Check recorded. Follow up the referral; record the outcome as a new check.');
        $this->get(route('health-surveillance.index'))->assertOk()->assertSeeInOrder(['Tom Achebe', 'Referred 10 Dec 2026']);

        $this->post(route('health-surveillance.checks.store', $tom), ['kind' => 'hearing', 'checked_on' => '2026-12-10', 'outcome' => 'fit'])
            ->assertSessionHas('status', 'Check recorded. Next one due 10 Dec 2027.');
        $this->get(route('health-surveillance.index'))->assertOk()->assertSee('Every check is in date.');

        $this->travelTo('2027-11-20 10:00:00');
        $this->get(route('health-surveillance.index'))->assertOk()->assertSeeInOrder(['Tom Achebe', 'Due 10 Dec 2027']);
        $enrolment = HealthSurveillanceEnrolment::sole();

        $this->delete(route('health-surveillance.enrolments.destroy', $enrolment))->assertSessionHas('status', 'They no longer need hearing (audiometry) checks. Past checks are kept.');
        $this->assertSame(0, HealthSurveillanceEnrolment::count());
        $this->assertSame(2, HealthSurveillanceCheck::count());
    }

    public function test_health_surveillance_is_for_hr_only(): void
    {
        $tom = User::factory()->create();
        $this->actingAs(User::factory()->create())->get(route('health-surveillance.index'))->assertForbidden();
        $this->get(route('health-surveillance.show', $tom))->assertForbidden();
        $this->actingAs(User::factory()->withPermissions('health_surveillance.view')->create())
            ->post(route('health-surveillance.enrolments.store'), ['user_id' => $tom->id, 'kind' => 'hearing'])->assertForbidden();
        $this->assertSame(0, HealthSurveillanceEnrolment::count());
    }
}
