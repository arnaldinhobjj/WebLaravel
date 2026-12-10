<?php

namespace Tests\Feature;

use App\Models\InsuranceClaim;
use App\Models\InsurancePolicy;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InsuranceTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_policy_is_added_renewed_and_claimed_on(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $finance = User::factory()->withPermissions('insurance.view', 'insurance.create', 'insurance.edit')->create(['name' => 'Fiona Finance']);
        $reader = User::factory()->withPermissions('insurance.view')->create();

        $this->actingAs($finance)->post(route('insurance.store'), ['kind' => 'property', 'insurer' => 'Harbour Mutual', 'policy_number' => 'HM-1', 'starts_on' => '2026-01-01', 'ends_on' => '2025-12-31', 'premium' => 'cheap'])
            ->assertSessionHasErrors(['ends_on' => 'It has to end after it starts.', 'premium' => 'Give the premium in pounds, e.g. 4,250.']);
        $this->post(route('insurance.store'), ['kind' => 'property', 'insurer' => 'Harbour Mutual', 'broker' => 'Keel Brokers', 'policy_number' => 'HM-PROP-2291', 'cover' => 'All buildings and contents', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'premium' => '18,400', 'excess' => '1,000', 'sum_insured' => '12,500,000', 'owner_id' => $finance->id])
            ->assertSessionHas('status', 'Added the Buildings and contents · Harbour Mutual policy.');
        $property = InsurancePolicy::sole();
        $this->assertSame([1840000, 100000, 1250000000], [$property->premium_cents, $property->excess_cents, $property->sum_insured_cents]);
        InsurancePolicy::create(['kind' => 'cyber', 'insurer' => 'Old Cyber Co', 'policy_number' => 'OC-1', 'starts_on' => '2025-01-01', 'ends_on' => '2025-12-31', 'premium_cents' => 90000]);

        $this->post(route('insurance.claims.store', $property), ['incident_on' => '2026-12-11', 'description' => ''])
            ->assertSessionHasErrorsIn('claim', ['incident_on' => 'That day hasn’t come yet.', 'description' => 'Say what happened and what was lost or damaged.']);
        $this->post(route('insurance.claims.store', $property), ['incident_on' => '2026-12-02', 'description' => 'Storm took slates off the warehouse roof', 'estimate' => '800'])
            ->assertSessionHas('status', 'Recorded the claim. The estimate is within the £1,000.00 excess.');
        $this->post(route('insurance.claims.store', $property), ['incident_on' => '2026-10-20', 'description' => 'Flood in the basement store', 'estimate' => '6,500'])
            ->assertSessionHas('status', 'Recorded the claim.');
        [$flood, $roof] = [InsuranceClaim::where('description', 'like', 'Flood%')->sole(), InsuranceClaim::where('description', 'like', 'Storm%')->sole()];

        $this->actingAs($reader)->get(route('insurance.index'))->assertOk()->assertDontSee('Add a policy')
            ->assertSeeInOrder(['Premiums this year', '£18,400.00', 'Renewing in 60 days', '1', 'Open claims', '2', 'Policies in force', 'Buildings and contents', 'Harbour Mutual via Keel Brokers', 'HM-PROP-2291', '2 open claims', '£18,400.00', '31 Dec 2026', 'in 21 days', 'Fiona Finance', 'Open claims', '20 Oct 2026', 'Flood in the basement store', 'Not yet made', 'chase', '2 Dec 2026', 'Ended policies (1)', 'Cyber · Old Cyber Co']);
        $this->post(route('insurance.claims.update', $flood), ['move' => 'submit', 'claim_reference' => 'C1', 'submitted_on' => '2026-12-01'])->assertForbidden();

        $this->actingAs($finance)->post(route('insurance.claims.update', $flood), ['move' => 'settle', 'settled' => '5000'])->assertStatus(409);
        $this->post(route('insurance.claims.update', $flood), ['move' => 'submit', 'submitted_on' => '2026-10-01'])
            ->assertSessionHasErrorsIn('claim'.$flood->id, ['claim_reference' => 'Give the insurer’s claim number.', 'submitted_on' => 'It can’t be made before the incident.']);
        $this->post(route('insurance.claims.update', $flood), ['move' => 'submit', 'claim_reference' => 'HMC-88120', 'submitted_on' => '2026-10-22'])->assertSessionHas('status', 'Marked as made to the insurer.');
        $this->post(route('insurance.claims.update', $flood), ['move' => 'settle', 'settled' => '5,750'])->assertSessionHas('status', 'Settled for £5,750.00.');
        $this->assertSame(['settled', 575000, '2026-12-10'], [$flood->fresh()->status, $flood->fresh()->settled_cents, $flood->fresh()->closed_on->toDateString()]);
        $this->post(route('insurance.claims.update', $roof), ['move' => 'withdraw'])->assertSessionHas('status', 'Withdrawn.');

        $this->post(route('insurance.renew', $property), ['ends_on' => '2026-12-31', 'premium' => '19,100', 'policy_number' => 'HM-PROP-2291/27'])->assertSessionHas('status', 'Renewed until 31 Dec 2027 at £19,100.00.');
        $this->post(route('insurance.renew', $property), ['ends_on' => '2026-12-31', 'premium' => '19,100'])->assertSessionHasErrorsIn('renew', ['ends_on' => 'Someone has already recorded this renewal; reload the page.']);
        $this->assertSame(['2027-01-01', '2027-12-31', 1910000, 'HM-PROP-2291/27'], [$property->fresh()->starts_on->toDateString(), $property->fresh()->ends_on->toDateString(), $property->fresh()->premium_cents, $property->fresh()->policy_number]);
        $this->get(route('insurance.index'))->assertSeeInOrder(['Open claims', '0', 'Paid out this year', '£5,750.00']);
    }
}
