<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\CardTransaction;
use App\Models\CompanyCard;
use App\Models\Department;
use App\Models\ExpenseClaim;
use App\Models\PurchaseOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BudgetReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_budgets_are_phased_over_the_year_against_approved_orders_with_a_forecast(): void
    {
        $this->travelTo('2026-03-14 10:00:00');
        [$facilities, $it, $security] = collect(['Facilities', 'IT', 'Security'])->map(fn (string $name): Department => Department::factory()->create(['name' => $name]))->all();
        Budget::create(['department_id' => $facilities->id, 'year' => 2026, 'amount_cents' => 1_000_000]);
        Budget::create(['department_id' => $it->id, 'year' => 2026, 'amount_cents' => 500_000]);
        Budget::create(['department_id' => $facilities->id, 'year' => 2025, 'amount_cents' => 500_000]);
        $people = collect([$facilities, $it, $security, null])->map(fn (?Department $department): User => User::factory()->create(['department_id' => $department?->id]));
        $order = fn (int $person, string $status, string $decidedOn, int $cents) => PurchaseOrder::factory()->create(['requested_by_id' => $people[$person]->id, 'status' => $status, 'decided_at' => $decidedOn.' 12:00:00', 'total_cents' => $cents]);
        $order(0, 'approved', '2026-01-10', 100_000);
        $order(0, 'received', '2026-03-01', 200_000);
        $order(0, 'rejected', '2026-03-02', 900_000);
        $order(0, 'approved', '2025-06-01', 600_000);
        PurchaseOrder::factory()->submitted(25_000)->create(['requested_by_id' => $people[0]->id]);
        $order(1, 'approved', '2026-02-15', 50_000);
        $order(2, 'approved', '2026-03-02', 10_000);
        $order(3, 'received', '2026-03-03', 7_000);
        foreach (['approved' => 2_500, 'pending' => 9_900] as $status => $cents) {
            ExpenseClaim::create(['user_id' => $people[0]->id, 'spent_on' => '2026-02-01', 'category' => 'travel', 'amount_cents' => $cents, 'merchant' => 'Rail', 'description' => 'Train', 'status' => $status]);
        }
        $card = CompanyCard::create(['holder_id' => $people[1]->id, 'name' => 'Visa', 'last_four' => '4421', 'is_active' => true]);
        CardTransaction::create(['company_card_id' => $card->id, 'spent_on' => '2026-03-01', 'merchant' => 'Cables', 'amount_cents' => 4_000, 'category' => 'equipment', 'status' => 'approved']);

        $viewer = User::factory()->withPermissions('budgets.view')->create();
        $this->actingAs($viewer)->get(route('reports.budget'))->assertOk()
            ->assertSee('20% of the year has gone.')
            ->assertSeeInOrder(['Budget', '£15,000.00', '£3,000.00 to date', 'Used', '£3,670.00', '£670.00 over to date', 'Forecast', '£18,350.00', 'Over or heading over', '1'])
            ->assertSeeInOrder(['Facilities', '£10,000.00', '£3,000.00', '£2,000.00', '£1,000.00 over', '£15,000.00', 'Heading over', '£25.00'])
            ->assertSeeInOrder(['IT', '£5,000.00', '£500.00', '£1,000.00', '£500.00 under', '£2,500.00', 'On track', '£40.00'])
            ->assertSeeInOrder(['Security', '—', '£100.00', '—', '—', '£500.00', 'No budget'])
            ->assertSeeInOrder(['No department', '£70.00'])
            ->assertSeeInOrder(['By month', 'Facilities', '£1,000.00', '—', '£2,000.00', '£3,000.00']);

        $csv = $this->get(route('reports.budget.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString('Facilities,10000.00,1000.00,0.00,2000.00,0.00,0.00,0.00,0.00,0.00,0.00,0.00,0.00,0.00,3000.00,2000.00,-1000.00,15000.00,25.00', $csv);

        $this->get(route('reports.budget', ['year' => 2025]))->assertOk()->assertSeeInOrder(['Facilities', '£5,000.00', '£6,000.00', '£5,000.00', '£1,000.00 over', '£6,000.00', 'Over budget']);
        $this->get(route('reports.budget', ['year' => 1999]))->assertOk()->assertSee('Purchase orders approved in 2026');

        $this->actingAs(User::factory()->withPermissions('reports.assets')->create())->get(route('reports.budget'))->assertForbidden();
    }
}
