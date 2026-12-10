<?php

namespace Tests\Feature;

use App\Models\Building;
use App\Models\LoadingDock;
use App\Models\Tag;
use App\Models\User;
use App\Models\YardTrailer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class YardTest extends TestCase
{
    use RefreshDatabase;

    public function test_trailers_are_checked_in_moved_onto_a_dock_and_checked_out(): void
    {
        $this->travelTo('2026-12-10 08:00:00');
        $warehouse = Building::factory()->create(['name' => 'Warehouse B']);
        $office = Building::factory()->create(['name' => 'Head office']);
        $dockOne = LoadingDock::create(['name' => 'Dock 1', 'building_id' => $warehouse->id]);
        $elsewhere = LoadingDock::create(['name' => 'Office dock', 'building_id' => $office->id]);
        $gate = User::factory()->withPermissions('yard.view', 'yard.create')->create(['name' => 'Alex Morgan']);
        $dockStaff = User::factory()->withPermissions('yard.view', 'yard.create', 'yard.edit')->create();
        $checkIn = ['trailer_number' => 'pw  40217', 'haulier' => 'Palletways', 'building_id' => $warehouse->id, 'purpose' => 'inbound', 'load' => 'loaded', 'seal_number' => '884120'];

        $this->actingAs($gate)->post(route('yard.store'), $checkIn)->assertSessionHas('status', 'Checked in PW 40217.');
        $this->post(route('yard.store'), [...$checkIn, 'trailer_number' => 'PW-40217'])
            ->assertSessionHasErrorsIn('checkIn', ['trailer_number' => 'PW-40217 is already in the yard; check it out first.']);
        $this->post(route('yard.store'), [...$checkIn, 'trailer_number' => 'NF-T09', 'purpose' => 'storage', 'load' => 'empty', 'bay' => 'y4']);
        $first = YardTrailer::where('trailer_number', 'PW 40217')->sole();
        $parked = YardTrailer::where('trailer_number', 'NF-T09')->sole();
        $this->assertSame(['PW40217', 'Y4'], [$first->on_yard_number, $parked->bay]);
        $this->put(route('yard.update', $first), ['load' => 'loaded', 'loading_dock_id' => $dockOne->id])->assertForbidden();

        $this->actingAs($dockStaff)->put(route('yard.update', $first), ['load' => 'loaded', 'loading_dock_id' => $elsewhere->id])
            ->assertSessionHasErrorsIn('move'.$first->id, ['loading_dock_id' => 'Pick a dock in use at Warehouse B.']);
        $this->put(route('yard.update', $first), ['load' => 'loaded', 'loading_dock_id' => $dockOne->id, 'seal_number' => '884120'])->assertSessionHas('status', 'Updated PW 40217.');
        $this->put(route('yard.update', $parked), ['load' => 'empty', 'loading_dock_id' => $dockOne->id])
            ->assertSessionHasErrorsIn('move'.$parked->id, ['loading_dock_id' => 'Another trailer is on Dock 1; move it off first.']);

        $this->travelTo('2026-12-12 09:30:00');
        $this->get(route('yard.index'))->assertOk()
            ->assertSeeInOrder(['In the yard', '2', 'On a dock', '1', 'Loaded, waiting to unload', '0', 'Over 48 hours', '2'])
            ->assertSeeInOrder(['PW 40217', 'Palletways', 'Warehouse B', 'On Dock 1', 'To unload', 'Loaded · seal 884120', 'Thu 10 Dec, 08:00', '2 days 1 h']);

        $this->actingAs($gate)->post(route('yard.depart', $first), ['departure_seal' => '884120'])->assertSessionHas('status', 'Checked out PW 40217 after 2 days 1 h.');
        $this->post(route('yard.depart', $first))->assertStatus(409);
        $this->assertSame([null, null, $gate->id], [$first->refresh()->on_yard_number, $first->loading_dock_id, $first->checked_out_by_id]);
        $this->actingAs($dockStaff)->put(route('yard.update', $first), ['load' => 'empty'])->assertStatus(409);
        $this->put(route('yard.update', $parked), ['load' => 'empty', 'loading_dock_id' => $dockOne->id])->assertSessionHas('status', 'Updated NF-T09.');

        $this->actingAs($gate)->post(route('yard.store'), $checkIn)->assertSessionHas('status', 'Checked in PW 40217.');
        $this->get(route('yard.index', ['tab' => 'history']))->assertSeeInOrder(['PW 40217', 'Thu 10 Dec, 08:00', 'Sat 12 Dec, 09:30', 'Alex Morgan', '2 days 1 h', '884120']);
    }

    public function test_only_the_yard_tags_see_and_change_it(): void
    {
        Tag::everyone()->update(['permissions' => []]);
        $trailer = YardTrailer::create(['trailer_number' => 'AB 1', 'haulier' => 'X', 'building_id' => Building::factory()->create()->id, 'purpose' => 'inbound', 'load' => 'loaded', 'arrived_at' => now()]);

        $this->actingAs(User::factory()->create())->get(route('yard.index'))->assertForbidden();
        $this->actingAs(User::factory()->withPermissions('yard.view')->create())->get(route('yard.index'))->assertOk()->assertSee('AB 1')->assertDontSee('Check a trailer in')->assertDontSee('Check out</summary>', false);
        $this->post(route('yard.store'), [])->assertForbidden();
        $this->post(route('yard.depart', $trailer))->assertForbidden();
    }
}
