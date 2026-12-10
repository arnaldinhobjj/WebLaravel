<?php

namespace Tests\Feature;

use App\Models\Fridge;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FridgeTest extends TestCase
{
    use RefreshDatabase;

    public function test_readings_are_logged_and_out_of_range_ones_need_an_action(): void
    {
        $this->travelTo('2026-12-09 08:30:00');
        $facilities = User::factory()->withPermissions('fridges.view', 'fridges.log', 'fridges.edit')->create();
        $cook = User::factory()->create(['name' => 'Tom Achebe']);

        $this->actingAs($facilities)->post(route('fridges.store'), ['name' => 'Canteen fridge', 'kind' => 'fridge'])->assertSessionHasNoErrors();
        $this->post(route('fridges.store'), ['name' => 'Odd one', 'kind' => 'fridge', 'min_c' => '6', 'max_c' => '2'])
            ->assertSessionHasErrors(['max_c' => 'The highest safe temperature must be above the lowest.'], errorBag: 'fridge');
        $fridge = Fridge::sole();
        $this->assertSame([0.0, 5.0], [$fridge->min_c, $fridge->max_c]);
        $freezer = Fridge::create(['name' => 'Canteen freezer', 'kind' => 'freezer', 'min_c' => -25, 'max_c' => -18]);

        // Everyone logs; an out-of-range reading needs to say what was done.
        $this->actingAs($cook)->post(route('fridges.readings.store', $fridge), ['temperature_c' => '3.24'])->assertSessionHas('status', 'Canteen fridge: 3.2 °C logged.');
        $this->post(route('fridges.readings.store', $freezer), ['temperature_c' => '-12'])
            ->assertSessionHasErrors(['action' => '-12 °C is outside -25 °C to -18 °C. Say what you did, such as moving food or calling maintenance.'], errorBag: 'reading'.$freezer->id);
        $this->post(route('fridges.readings.store', $freezer), ['temperature_c' => '-12', 'action' => 'Door left open; closed it and moved stock.'])
            ->assertSessionHas('status', 'Canteen freezer: -12 °C logged as out of range.');

        $this->assertSame('ok', $fridge->fresh()->status());
        $this->assertSame('out', $freezer->fresh()->status());
        $this->get(route('fridges.index'))->assertOk()->assertSeeInOrder(['Out of range', '1', 'No reading today', '0', 'OK today', '1', 'Canteen freezer', '-12 °C', 'Tom Achebe', 'Canteen fridge', '3.2 °C'])
            ->assertDontSee('Add a fridge');
        $this->get(route('fridges.show', $freezer))->assertSee('Door left open; closed it and moved stock.');
        $this->post(route('fridges.store'), ['name' => 'Mine', 'kind' => 'fridge'])->assertForbidden();

        // Tomorrow nothing has been read yet.
        $this->travelTo('2026-12-10 07:00:00');
        $this->assertSame('missing', $fridge->fresh()->status());

        $this->actingAs($facilities)->post(route('fridges.retire', $fridge));
        $this->actingAs($cook)->post(route('fridges.readings.store', $fridge), ['temperature_c' => '3'])->assertStatus(422);

        Tag::everyone()->update(['permissions' => []]);
        $this->actingAs(User::factory()->create())->get(route('fridges.index'))->assertForbidden();
    }
}
