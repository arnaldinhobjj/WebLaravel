<?php

namespace Tests\Feature;

use App\Models\FirstAidKit;
use App\Models\FirstAidTreatment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FirstAidTest extends TestCase
{
    use RefreshDatabase;

    public function test_first_aiders_record_treatments_and_are_told_to_report_hospital_visits(): void
    {
        $this->travelTo('2026-12-07 14:00:00');
        $firstAider = User::factory()->withPermissions('first_aid.view', 'first_aid.create', 'incidents.view', 'incidents.create')->create();
        $tom = User::factory()->create(['name' => 'Tom Achebe']);

        $this->actingAs($firstAider)->post(route('first-aid.treatments.store'), ['occurred_at' => '2026-12-07 13:10', 'injury' => 'Cut', 'treatment' => 'Plaster', 'outcome' => 'work'])
            ->assertSessionHasErrors(['user_id' => 'Choose who was treated, or type a visitor’s name.']);
        $this->post(route('first-aid.treatments.store'), ['occurred_at' => '2026-12-07 15:00', 'user_id' => $tom->id, 'injury' => 'Cut', 'treatment' => 'Plaster', 'outcome' => 'work'])
            ->assertSessionHasErrors(['occurred_at' => 'Record first aid once it has been given.']);
        $this->post(route('first-aid.treatments.store'), ['occurred_at' => '2026-12-07 13:10', 'user_id' => $tom->id, 'patient_name' => 'ignored', 'injury' => 'Cut to thumb', 'treatment' => 'Cleaned and dressed', 'outcome' => 'work'])
            ->assertSessionHas('status', 'Recorded first aid for Tom Achebe.')->assertSessionMissing('reportIncident', true);
        $this->assertNull(FirstAidTreatment::sole()->patient_name);

        $this->post(route('first-aid.treatments.store'), ['occurred_at' => '2026-12-07 13:30', 'patient_name' => 'Jo Brennan', 'injury' => 'Fall on stairs', 'treatment' => 'Ice pack', 'outcome' => 'hospital'])
            ->assertSessionHas('status', 'Recorded first aid for Jo Brennan. They went to hospital, so report it as an incident too.');
        $this->followRedirects($this->post(route('first-aid.treatments.store'), ['occurred_at' => '2026-12-07 13:40', 'patient_name' => 'Jo Brennan', 'injury' => 'Fall', 'treatment' => 'x', 'outcome' => 'ambulance']))
            ->assertOk()->assertSee('Report it as an incident');

        $this->get(route('first-aid.index'))->assertOk()->assertSeeInOrder(['Jo Brennan', 'Visitor', 'Tom Achebe', 'Cut to thumb']);
        $this->delete(route('first-aid.treatments.destroy', FirstAidTreatment::first()))->assertForbidden();
    }

    public function test_kits_are_checked_monthly_and_missing_items_need_a_note(): void
    {
        $this->travelTo('2026-12-07 09:00:00');
        $manager = User::factory()->withPermissions('first_aid.view', 'first_aid.edit')->create();

        $this->actingAs($manager)->post(route('first-aid.kits.store'), ['name' => 'Workshop kit', 'location' => 'By the sink'])->assertSessionHasNoErrors();
        $kit = FirstAidKit::sole();
        $this->assertTrue($kit->needsAttention());

        $this->post(route('first-aid.kits.check', $kit), ['fully_stocked' => '0'])->assertSessionHasErrors(['note' => 'Say what is missing.']);
        $this->post(route('first-aid.kits.check', $kit), ['fully_stocked' => '0', 'note' => 'No eye wash'])->assertSessionHas('status', 'Noted that Workshop kit is short: No eye wash.');
        $this->assertTrue($kit->fresh()->needsAttention());

        $this->travelTo('2026-12-08 09:00:00');
        $this->post(route('first-aid.kits.check', $kit), ['fully_stocked' => '1'])->assertSessionHas('status', 'Checked Workshop kit. Next check by 8 Jan.');
        $this->assertFalse($kit->fresh()->needsAttention());

        $this->travelTo('2027-01-09 09:00:00');
        $this->assertTrue($kit->fresh()->needsAttention());
        $this->get(route('first-aid.index'))->assertOk()->assertSee('Overdue');
    }

    public function test_treatments_are_hidden_from_everyone_without_the_permission(): void
    {
        $this->actingAs(User::factory()->create())->get(route('first-aid.index'))->assertForbidden();
    }
}
