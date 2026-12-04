<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\Department;
use App\Models\PurchaseOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BudgetTest extends TestCase
{
    use RefreshDatabase;

    public function test_budgets_count_the_departments_approved_orders_and_warn_before_going_over(): void
    {
        $this->travelTo('2026-12-04 10:00:00');
        $facilities = Department::factory()->create(['name' => 'Facilities']);
        $other = Department::factory()->create(['name' => 'IT']);
        $requester = User::factory()->create(['department_id' => $facilities->id]);
        $approver = User::factory()->withPermissions('purchase_orders.view', 'purchase_orders.approve', 'budgets.view', 'budgets.edit')->create(['department_id' => $other->id]);
        Budget::create(['department_id' => $facilities->id, 'year' => 2026, 'amount_cents' => 50000]);

        $spent = PurchaseOrder::factory()->submitted(10000)->create(['requested_by_id' => $requester->id]);
        $spent->move('approve', $approver);
        $spent->move('receive', $requester);
        $committed = PurchaseOrder::factory()->submitted(5000)->create(['requested_by_id' => $requester->id]);
        $committed->move('approve', $approver);
        $waiting = PurchaseOrder::factory()->submitted(15000)->create(['requested_by_id' => $requester->id]);
        PurchaseOrder::factory()->submitted(90000)->create(['requested_by_id' => $approver->id]);

        $this->assertSame(['committed' => 10000, 'spent' => 20000, 'waiting' => 30000], Budget::usage($facilities->id, 2026));

        $this->actingAs($approver)->get(route('budgets.index'))
            ->assertSeeInOrder(['Facilities', '£200.00', '£100.00', '£300.00', '£200.00', '60%']);
        $this->get(route('purchase-orders.show', $waiting))->assertSee('Facilities budget 2026: £300.00 of £500.00 used.')->assertSee('Approving this order goes £100.00 over budget.');

        $this->put(route('budgets.update'), ['year' => 2026, 'amounts' => [$facilities->id => '1,000', $other->id => '250.5']])->assertSessionHas('status', 'Budgets for 2026 saved.');
        $this->assertSame([100000, 25050], Budget::orderBy('department_id')->pluck('amount_cents')->all());
        $this->get(route('purchase-orders.show', $waiting))->assertSee('£400.00 left after this order.');

        $this->put(route('budgets.update'), ['year' => 2026, 'amounts' => [$other->id => '']]);
        $this->assertSame(1, Budget::count());
        $this->put(route('budgets.update'), ['year' => 2026, 'amounts' => [999 => '5']])->assertSessionHasErrors('amounts');

        $viewer = User::factory()->withPermissions('budgets.view')->create();
        $this->actingAs($viewer)->put(route('budgets.update'), ['year' => 2026, 'amounts' => []])->assertForbidden();
        $this->get(route('budgets.index', ['year' => 2025]))->assertOk()->assertDontSee('budget-input', false);
    }
}
