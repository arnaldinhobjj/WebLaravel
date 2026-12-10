<?php

namespace Tests\Feature;

use App\Models\ExpenseClaim;
use App\Models\MileageJourney;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MileageTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_journey_is_claimed_at_the_hmrc_rate_and_approved_without_a_receipt(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $driver = User::factory()->withPermissions('expenses.view', 'expenses.create')->create();

        $this->actingAs($driver)->post(route('mileage.store'), [
            'travelled_on' => '2026-12-09', 'from_place' => 'Building C', 'to_place' => 'Leeds depot', 'is_return' => '1',
            'purpose' => 'Quarterly review', 'miles' => '30', 'vehicle' => 'car', 'passengers' => 1,
        ])->assertSessionHas('status', 'Claimed £30.00 for 60 mi (60 mi at 45p, 1 passenger at 5p). It now waits for approval.');

        $claim = ExpenseClaim::sole();
        $this->assertSame(['mileage', 3000, 'pending', 'Building C to Leeds depot and back: Quarterly review'], [$claim->category, $claim->amount_cents, $claim->status, $claim->description]);
        $this->assertFalse($claim->isMissingReceipt());

        $approver = User::factory()->withPermissions('expenses.view', 'expenses.approve')->create();
        $this->actingAs($approver)->get(route('expenses.show', $claim))->assertSee('60 mi by car or van · 60 mi at 45p, 1 passenger at 5p');
        $this->post(route('expenses.decide', $claim), ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertSame('approved', $claim->refresh()->status);

        $this->actingAs($driver)->get(route('mileage.index'))->assertSee('9,940 left at the full rate')->assertSee('£30.00');
    }

    public function test_car_miles_past_ten_thousand_in_the_tax_year_drop_to_the_reduced_rate(): void
    {
        $this->travelTo('2027-03-20 10:00:00');
        $driver = User::factory()->withPermissions('expenses.view', 'expenses.create')->create();
        $earlier = fn (string $status, float $miles, string $on) => MileageJourney::create([
            'user_id' => $driver->id, 'travelled_on' => $on, 'from_place' => 'A', 'to_place' => 'B', 'purpose' => 'Visits',
            'vehicle' => 'car', 'miles' => $miles, 'full_rate_miles' => $miles,
            'expense_claim_id' => ExpenseClaim::create(['user_id' => $driver->id, 'spent_on' => $on, 'category' => 'mileage', 'amount_cents' => 1, 'description' => 'Visits', 'status' => $status])->id,
        ]);
        $earlier('approved', 9000, '2026-06-01');
        $earlier('pending', 980, '2027-03-01');
        $earlier('rejected', 500, '2027-03-02');
        $earlier('approved', 5000, '2026-04-05');
        $earlier('approved', 5, '2027-04-05');

        $journey = ['travelled_on' => '2027-03-19', 'from_place' => 'Building C', 'to_place' => 'Port', 'purpose' => 'Customs', 'miles' => '30', 'vehicle' => 'car'];
        $this->actingAs($driver)->post(route('mileage.store'), $journey)
            ->assertSessionHas('status', 'Claimed £10.50 for 30 mi (15 mi at 45p, 15 mi at 25p). It now waits for approval.');
        $this->post(route('mileage.store'), ['vehicle' => 'bicycle', 'passengers' => 2] + $journey)
            ->assertSessionHas('status', 'Claimed £6.00 for 30 mi (30 mi at 20p). It now waits for approval.');

        $this->travelTo('2027-04-06 10:00:00');
        $this->post(route('mileage.store'), ['travelled_on' => '2027-04-06'] + $journey)
            ->assertSessionHas('status', 'Claimed £13.50 for 30 mi (30 mi at 45p). It now waits for approval.');
    }

    public function test_mileage_cannot_be_claimed_as_a_plain_expense(): void
    {
        $this->actingAs(User::factory()->withPermissions('expenses.view', 'expenses.create')->create())
            ->post(route('expenses.store'), ['spent_on' => today()->toDateString(), 'category' => 'mileage', 'amount' => '400', 'description' => 'Driving'])
            ->assertSessionHasErrors(['category' => 'Claim mileage on the Mileage page, which works out the rate from the miles.']);
        $this->assertSame(0, ExpenseClaim::count());
    }
}
