<?php

namespace Tests\Feature;

use App\Models\Meter;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UtilitiesTest extends TestCase
{
    use RefreshDatabase;

    private User $reader;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-04 10:00:00');
        $this->reader = User::factory()->withPermissions('utilities.view', 'utilities.create', 'utilities.edit', 'utilities.delete')->create();
    }

    public function test_readings_give_the_use_per_day_and_flag_an_unusual_jump(): void
    {
        $meter = Meter::factory()->create(['name' => 'Warehouse water', 'utility' => 'water', 'unit' => 'm³']);
        foreach (['2026-08-01' => 100, '2026-08-31' => 160, '2026-09-30' => 220, '2026-10-30' => 280, '2026-11-29' => 430] as $day => $value) {
            $meter->readings()->create(['read_on' => $day, 'value' => $value]);
        }

        $periods = $meter->periods();
        $this->assertSame([2.0, 2.0, 2.0, 5.0], array_column($periods, 'per_day'));
        $this->assertSame([false, false, false, true], array_column($periods, 'unusual'));

        $this->actingAs($this->reader)->get(route('utilities.index'))->assertSee('1 unusually high.')->assertSee('5 m³');
        $this->get(route('utilities.show', $meter))->assertSee('150 <span class="muted small">in 30 days</span>', false);
    }

    public function test_a_reading_cannot_go_down_or_repeat_a_day(): void
    {
        $meter = Meter::factory()->create(['unit' => 'kWh']);
        $meter->readings()->create(['read_on' => '2026-11-01', 'value' => 1000]);
        $meter->readings()->create(['read_on' => '2026-12-01', 'value' => 1600]);

        $this->actingAs($this->reader)->post(route('utilities.readings.store', $meter), ['read_on' => '2026-12-04', 'value' => 900])
            ->assertSessionHasErrors(['value' => 'Lower than the reading on 1 Dec 2026 (1,600). If the meter was replaced, add it as a new meter.']);
        $this->post(route('utilities.readings.store', $meter), ['read_on' => '2026-11-15', 'value' => 1700])->assertSessionHasErrors('value');
        $this->post(route('utilities.readings.store', $meter), ['read_on' => '2026-12-01', 'value' => 1700])->assertSessionHasErrors('read_on');
        $this->post(route('utilities.readings.store', $meter), ['read_on' => '2026-12-05', 'value' => 1700])->assertSessionHasErrors('read_on');

        $this->post(route('utilities.readings.store', $meter), ['read_on' => '2026-12-04', 'value' => 1720.5])
            ->assertSessionHas('status', 'Reading saved. 120.5 kWh used since 1 Dec.');
        $this->assertSame(3, $meter->readings()->count());
    }

    public function test_overdue_readings_are_flagged_and_the_export_lists_every_reading(): void
    {
        $meter = Meter::factory()->create(['name' => '=Gas meter', 'utility' => 'gas', 'unit' => 'm³', 'read_every_days' => 30]);
        $meter->readings()->create(['read_on' => '2026-10-01', 'value' => 50]);
        $meter->readings()->create(['read_on' => '2026-10-31', 'value' => 80]);

        $this->assertTrue($meter->fresh()->isReadingOverdue());
        $this->actingAs($this->reader)->get(route('utilities.index'))->assertSee('1 reading overdue.')->assertSee('Overdue · 30 Nov');

        $csv = $this->get(route('utilities.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString("\"'=Gas meter\",Gas,,2026-10-31,80,m³,30,30,1", $csv);
    }

    public function test_viewers_cannot_record_or_remove_readings(): void
    {
        $meter = Meter::factory()->create();
        $reading = $meter->readings()->create(['read_on' => '2026-11-01', 'value' => 10]);
        $viewer = User::factory()->create();

        $this->actingAs($viewer)->get(route('utilities.show', $meter))->assertOk()->assertDontSee('Add a reading');
        $this->post(route('utilities.readings.store', $meter), ['read_on' => '2026-12-01', 'value' => 20])->assertForbidden();
        $this->delete(route('utilities.readings.destroy', [$meter, $reading]))->assertForbidden();
        $this->post(route('utilities.store'), ['name' => 'X'])->assertForbidden();

        $other = Meter::factory()->create();
        $this->actingAs($this->reader)->delete(route('utilities.readings.destroy', [$other, $reading]))->assertNotFound();

        Tag::everyone()->update(['permissions' => []]);
        $this->actingAs($viewer->fresh())->get(route('utilities.index'))->assertForbidden();
    }
}
