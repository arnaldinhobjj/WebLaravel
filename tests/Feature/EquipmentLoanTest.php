<?php

namespace Tests\Feature;

use App\Models\Equipment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EquipmentLoanTest extends TestCase
{
    use RefreshDatabase;

    public function test_equipment_is_lent_out_and_taken_back_with_its_history_kept(): void
    {
        $this->travelTo('2026-12-04 10:00:00');
        $storekeeper = User::factory()->withPermissions('equipment.view', 'equipment.lend')->create(['name' => 'Priya Natarajan']);
        $tom = User::factory()->create(['name' => 'Tom Achebe']);
        $drill = Equipment::factory()->create(['name' => 'Cordless drill', 'status' => 'in_store']);

        $this->actingAs($storekeeper)->post(route('equipment.lend', $drill), ['user_id' => $tom->id, 'due_back_on' => '2026-12-01'])
            ->assertSessionHasErrors(['due_back_on' => 'The date it comes back can’t be in the past.']);
        $this->post(route('equipment.lend', $drill), ['user_id' => $tom->id, 'due_back_on' => '2026-12-08', 'purpose' => 'Shelving in aisle 4'])
            ->assertSessionHas('status', "Lent {$drill->label()} to Tom Achebe.");
        $this->assertSame([$tom->id, 'in_use'], [$drill->fresh()->assigned_to_id, $drill->fresh()->status]);
        $this->post(route('equipment.lend', $drill), ['user_id' => $storekeeper->id])->assertSessionHasErrors(['user_id' => 'Cordless drill is out with Tom Achebe. Take it back first.']);

        $this->travelTo('2026-12-09 10:00:00');
        $this->get(route('equipment.index', ['tab' => 'on_loan']))->assertSee('Cordless drill')->assertSee('Due back 8 Dec');
        $this->get(route('equipment.show', $drill))->assertSee('Overdue since 8 Dec 2026')->assertSee('Take it back');

        $this->post(route('equipment.take-back', $drill), ['needs_repair' => '1'])->assertSessionHasErrors(['return_note' => 'Say what is wrong with it.']);
        $this->post(route('equipment.take-back', $drill), ['needs_repair' => '1', 'return_note' => 'Chuck slips'])
            ->assertSessionHas('status', "{$drill->label()} is back from Tom Achebe and needs repair.");
        $this->assertSame([null, 'in_repair'], [$drill->fresh()->assigned_to_id, $drill->fresh()->status]);
        $this->get(route('equipment.show', $drill))->assertSee('Shelving in aisle 4 · Back: Chuck slips')->assertDontSee('Lend it out');
        $this->get(route('equipment.index', ['tab' => 'on_loan']))->assertDontSee('Cordless drill');

        $this->actingAs(User::factory()->withPermissions('equipment.view')->create())
            ->post(route('equipment.lend', Equipment::factory()->create()), ['user_id' => $tom->id])->assertForbidden();
    }
}
