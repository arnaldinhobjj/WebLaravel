<?php

namespace Tests\Feature;

use App\Models\Contract;
use App\Models\Supplier;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContractTest extends TestCase
{
    use RefreshDatabase;

    public function test_renewing_contracts_roll_on_and_show_when_notice_is_due(): void
    {
        $this->travelTo('2026-12-04 10:00:00');
        $lifts = Contract::factory()->create(['title' => 'Lift maintenance', 'starts_on' => '2024-01-13', 'ends_on' => '2025-01-13', 'auto_renews' => true, 'renewal_months' => 12, 'notice_days' => 30]);
        $cleaning = Contract::factory()->create(['title' => 'Office cleaning', 'ends_on' => '2027-08-01', 'notice_days' => 30]);
        $ended = Contract::factory()->create(['title' => 'Electrical consumables', 'ends_on' => '2026-10-01']);
        $open = Contract::factory()->create(['title' => 'Waste collection', 'ends_on' => null]);

        $this->assertSame(['2027-01-13', '2026-12-14'], [$lifts->currentEnd()->toDateString(), $lifts->noticeBy()->toDateString()]);
        $this->assertTrue($lifts->needsDecision());
        $this->assertFalse($cleaning->needsDecision());
        $this->assertTrue($ended->hasEnded());
        $this->assertSame([null, false], [$open->noticeBy(), $open->needsDecision()]);

        $viewer = User::factory()->withPermissions('contracts.view', 'suppliers.view')->create();
        $this->actingAs($viewer)->get(route('contracts.index', ['tab' => 'decide']))->assertSee('Lift maintenance')->assertDontSee('Office cleaning');
        $this->get(route('contracts.index'))->assertSee('Office cleaning')->assertSee('Waste collection')->assertDontSee('Electrical consumables');
        $this->get(route('contracts.index', ['tab' => 'ended']))->assertSee('Electrical consumables')->assertDontSee('Lift maintenance');
        $this->get(route('contracts.show', $lifts))->assertSee('Give notice by')->assertSee('14 Dec 2026')->assertSee('Renews 13 Jan 2027');
        $this->get(route('suppliers.show', $lifts->supplier))->assertSee('Lift maintenance');
        $this->get(route('calendar.index', ['month' => '2026-12']))->assertSee('Notice by: Lift maintenance');
        $this->get(route('calendar.index', ['month' => '2027-01']))->assertSee('Renews: Lift maintenance');
        $this->get(route('contracts.create'))->assertForbidden();
    }

    public function test_contracts_are_added_and_changed_by_people_allowed_to(): void
    {
        $manager = User::factory()->withPermissions('contracts.view', 'contracts.create', 'contracts.edit', 'contracts.delete')->create();
        $supplier = Supplier::factory()->create();
        $fields = ['supplier_id' => $supplier->id, 'title' => 'Lift maintenance', 'starts_on' => '2026-01-01', 'notice_days' => 30, 'renewal_months' => 12, 'auto_renews' => '1'];

        $this->actingAs($manager)->post(route('contracts.store'), $fields)
            ->assertSessionHasErrors(['ends_on' => 'A contract that renews by itself needs an end date to renew from.']);
        $this->post(route('contracts.store'), [...$fields, 'ends_on' => '2025-12-01'])->assertSessionHasErrors('ends_on');
        $this->post(route('contracts.store'), [...$fields, 'ends_on' => '2027-01-01', 'annual_value' => '6,400'])->assertSessionHasNoErrors();

        $contract = Contract::sole();
        $this->assertSame([true, 640000], [$contract->auto_renews, $contract->annual_value_cents]);
        $this->put(route('contracts.update', $contract), [...$fields, 'auto_renews' => '0', 'ends_on' => '2027-01-01'])->assertSessionHasNoErrors();
        $this->assertFalse($contract->fresh()->auto_renews);
        $this->delete(route('contracts.destroy', $contract))->assertRedirect(route('contracts.index'));
        $this->assertModelMissing($contract);

        Tag::everyone()->update(['permissions' => []]);
        $this->actingAs(User::factory()->create())->get(route('contracts.index'))->assertForbidden();
    }
}
