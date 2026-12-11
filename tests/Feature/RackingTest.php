<?php

namespace Tests\Feature;

use App\Models\RackingDamage;
use App\Models\RackingRun;
use App\Models\Tag;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RackingTest extends TestCase
{
    use RefreshDatabase;

    public function test_damage_grades_and_inspections_decide_whether_a_run_can_be_used(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $warehouse = Warehouse::factory()->create(['name' => 'Main store']);
        $keeper = User::factory()->withPermissions('racking.view', 'racking.report', 'racking.edit')->create(['name' => 'Priya Natarajan']);
        $this->actingAs($keeper);

        $this->post(route('racking.store'), ['reference' => 'aisle 4', 'warehouse_id' => $warehouse->id, 'description' => '8 bays × 4 levels'])
            ->assertSessionHas('status', 'Added run AISLE 4. Record its last expert inspection.');
        $run = RackingRun::sole();
        $this->assertSame('never', $run->status());

        $this->post(route('racking.inspections.store', $run), ['inspected_on' => '2026-12-01', 'kind' => 'internal', 'inspector' => 'Priya Natarajan']);
        $this->assertSame('overdue', $run->refresh()->status(), 'No expert inspection on record yet.');
        $this->post(route('racking.inspections.store', $run), ['inspected_on' => '2026-11-20', 'kind' => 'expert', 'inspector' => 'R. Patel, SEMA approved']);
        $this->assertSame('ok', $run->refresh()->status());

        // Anyone can report damage; amber gives four weeks to repair.
        $this->actingAs(User::factory()->withPermissions('racking.view', 'racking.report')->create());
        $this->post(route('racking.damages.store', $run), ['severity' => 'amber', 'description' => 'Upright dented'])
            ->assertSessionHasErrors(['position' => 'Say where: bay, beam or upright and level.'], errorBag: 'damage');
        $this->post(route('racking.damages.store', $run), ['position' => 'Bay 3, front upright', 'severity' => 'amber', 'description' => 'Upright dented by a forklift'])
            ->assertSessionHas('status', 'Amber damage reported. Don’t reload it once emptied, and get it repaired by 7 Jan 2027.');
        $amber = RackingDamage::sole();
        $this->assertSame('amber', $run->refresh()->status());
        $this->get(route('racking.show', $run))->assertSee('Repair by 7 Jan 2027')->assertDontSee('Repaired</button>', false);
        $this->post(route('racking.damages.repair', [$run, $amber]))->assertForbidden();

        $this->post(route('racking.damages.store', $run), ['position' => 'Bay 5, beam level 2', 'severity' => 'red', 'description' => 'Beam connector sheared'])
            ->assertSessionHas('status', 'Red damage reported on run AISLE 4. Offload it now and keep it out of use until it is repaired.');
        $red = RackingDamage::where('severity', 'red')->sole();
        $this->assertSame('red', $run->refresh()->status());
        $this->get(route('racking.index'))->assertSee('Do not use · red damage');

        $this->actingAs($keeper);
        $this->post(route('racking.damages.repair', [$run, $red]), ['repair_note' => 'New beam fitted'])->assertSessionHas('status', 'Marked as repaired.');
        $this->post(route('racking.damages.repair', [$run, $red]))->assertSessionHas('status', 'That was already marked as repaired.');
        $this->assertSame('amber', $run->refresh()->status());

        // Amber left past its four weeks counts as red.
        $this->travelTo('2027-01-08 09:00:00');
        $this->post(route('racking.inspections.store', $run), ['inspected_on' => '2027-01-08', 'kind' => 'internal', 'inspector' => 'Priya Natarajan']);
        $this->assertTrue($amber->refresh()->isRed());
        $this->assertSame('red', $run->refresh()->status());
        $this->get(route('racking.show', $run))->assertSee('Repair overdue: now red');

        $this->post(route('racking.damages.repair', [$run, $amber]));
        $this->assertSame('ok', $run->refresh()->status());
    }

    public function test_everyone_can_report_damage_but_not_manage_the_register(): void
    {
        $run = RackingRun::create(['reference' => 'A1']);
        $this->actingAs(User::factory()->create());

        $this->get(route('racking.show', $run))->assertOk()->assertSee('Report damage')->assertDontSee('Record an inspection');
        $this->post(route('racking.damages.store', $run), ['position' => 'Bay 1', 'severity' => 'green', 'description' => 'Scuffed paint on the upright'])
            ->assertSessionHas('status', 'Green damage noted. It will be checked at the next inspection.');
        $this->post(route('racking.store'), ['reference' => 'A2'])->assertForbidden();
        $this->post(route('racking.inspections.store', $run), ['inspected_on' => today()->toDateString(), 'kind' => 'internal', 'inspector' => 'Me'])->assertForbidden();

        Tag::everyone()->update(['permissions' => []]);
        $this->actingAs(User::factory()->create())->get(route('racking.index'))->assertForbidden();
    }
}
