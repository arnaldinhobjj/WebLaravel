<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WaterOutlet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WaterHygieneTest extends TestCase
{
    use RefreshDatabase;

    private function engineer(): User
    {
        return User::factory()->withPermissions('water.view', 'water.log', 'water.edit')->create(['name' => 'Sam Okafor']);
    }

    public function test_readings_out_of_range_and_overdue_checks_are_flagged(): void
    {
        $this->travelTo('2026-12-01 09:00:00');
        $this->actingAs($this->engineer())->post(route('water.outlets.store'), ['name' => 'Canteen sink hot', 'supply' => 'hot'])
            ->assertSessionHas('status', 'Added Canteen sink hot to the water log.');
        $this->post(route('water.outlets.store'), ['name' => 'Plant room shower', 'supply' => 'cold', 'little_used' => '1'])->assertSessionHasNoErrors();
        $sink = WaterOutlet::where('name', 'Canteen sink hot')->sole();
        $shower = WaterOutlet::where('name', 'Plant room shower')->sole();
        $this->get(route('water.index'))->assertSee('2 outlets need attention');

        $this->post(route('water.temperature', $sink), ['temperature' => '46.5'])
            ->assertSessionHas('warning', 'Canteen sink hot read 46.5°C; it should be 50°C or more. Run the outlet for two minutes and check again, and report it if it is still out.');
        $this->post(route('water.temperature', $shower), ['temperature' => '12.25'])->assertSessionHasErrorsIn('outlet'.$shower->id, 'temperature');
        $this->post(route('water.temperature', $shower), ['temperature' => '12'])->assertSessionHas('status', 'Plant room shower read 12.0°C.');
        $this->post(route('water.flush', $shower))->assertSessionHas('status', 'Flushed Plant room shower.');
        $this->get(route('water.index'))->assertSee('1 outlet needs attention')->assertSeeInOrder(['Canteen sink hot', '46.5°C', 'Plant room shower']);

        $this->post(route('water.temperature', $sink), ['temperature' => '58'])->assertSessionHas('status');
        $this->get(route('water.index'))->assertSee('All 2 outlets in order');
        $this->post(route('water.flush', $sink))->assertStatus(422);

        $this->travelTo('2026-12-09 09:00:00');
        $this->assertTrue($shower->fresh()->isFlushOverdue());
        $this->assertFalse($sink->fresh()->needsAttention());
        $this->travelTo('2027-01-01 09:00:00');
        $this->assertTrue($sink->fresh()->isTemperatureOverdue());
    }

    public function test_only_the_water_team_records_checks(): void
    {
        $outlet = WaterOutlet::create(['name' => 'Gym shower', 'supply' => 'hot', 'little_used' => true]);
        $viewer = User::factory()->withPermissions('water.view')->create();

        $this->actingAs($viewer)->get(route('water.index'))->assertOk()->assertDontSee('Flushed now');
        $this->post(route('water.flush', $outlet))->assertForbidden();
        $this->actingAs(User::factory()->create())->get(route('water.index'))->assertForbidden();
    }
}
