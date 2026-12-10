<?php

namespace Tests\Feature;

use App\Models\GrittingArea;
use App\Models\GrittingRun;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GrittingTest extends TestCase
{
    use RefreshDatabase;

    public function test_rounds_are_logged_against_areas_and_salt_stock(): void
    {
        $this->travelTo('2026-12-09 06:30:00');
        $facilities = User::factory()->withPermissions('gritting.view', 'gritting.log', 'gritting.edit')->create(['name' => 'Sam Okafor']);

        $this->actingAs($facilities)->post(route('gritting.areas.store'), ['name' => 'Main gate path']);
        $this->post(route('gritting.areas.store'), ['name' => 'Staff car park']);
        $this->post(route('gritting.areas.store'), ['name' => 'Old yard']);
        [$path, $carPark, $yard] = GrittingArea::orderBy('position')->get()->all();
        $this->post(route('gritting.areas.toggle', $yard))->assertSessionHas('status', 'Old yard taken off the list.');

        $this->post(route('gritting.deliveries.store'), ['delivered_on' => '2026-11-01', 'kg' => 1000, 'supplier' => 'Northern Salt'])
            ->assertSessionHas('status', '1000 kg of salt added. 1000 kg in stock.');

        $this->post(route('gritting.runs.store'), ['areas' => [$yard->id], 'salt_kg' => 50])->assertSessionHasErrors(['areas.0' => 'Tick the areas you gritted.'], errorBag: 'run');
        $this->post(route('gritting.runs.store'), ['salt_kg' => 50])->assertSessionHasErrors(['areas' => 'Tick the areas you gritted.'], errorBag: 'run');
        $this->post(route('gritting.runs.store'), ['areas' => [$path->id], 'salt_kg' => 50, 'done_at' => '2026-12-09T09:00'])->assertSessionHasErrors(['done_at' => 'The round can’t be in the future.'], errorBag: 'run');

        $this->post(route('gritting.runs.store'), ['areas' => [$path->id, $carPark->id], 'salt_kg' => 300, 'air_temp_c' => '-2.5', 'done_at' => '2026-12-08T06:00'])
            ->assertSessionHas('status', 'Gritting logged. 700 kg of salt left.');
        $this->post(route('gritting.runs.store'), ['areas' => [$path->id], 'salt_kg' => 250, 'note' => 'Snow from 5am'])
            ->assertSessionHas('status', 'Gritting logged. Only 450 kg of salt left: order more.');

        // Renaming an area later doesn't change what past rounds say.
        $path->update(['name' => 'Gatehouse path']);
        $this->assertSame(['Main gate path', 'Staff car park'], GrittingRun::oldest('done_at')->first()->areas);

        $this->get(route('gritting.index'))->assertOk()
            ->assertSeeInOrder(['Last gritted', '0 seconds ago', 'Salt in stock', '450 kg', 'Since 1 Oct', '2 rounds · 550 kg'])
            ->assertSeeInOrder(['Wed 9 Dec, 06:30', 'Main gate path', 'Snow from 5am', '250 kg', 'Sam Okafor', 'Tue 8 Dec, 06:00', 'Main gate path, Staff car park', '-2.5 °C']);

        $anyone = User::factory()->create();
        $this->actingAs($anyone)->get(route('gritting.index'))->assertOk()->assertDontSee('Log a round');
        $this->post(route('gritting.runs.store'), ['areas' => [$path->id], 'salt_kg' => 10])->assertForbidden();
    }

    public function test_the_areas_ticked_are_kept_when_a_round_fails_to_save(): void
    {
        $this->actingAs(User::factory()->withPermissions('gritting.view', 'gritting.log')->create());
        $path = GrittingArea::create(['name' => 'Main gate path', 'active' => true, 'position' => 1]);
        $carPark = GrittingArea::create(['name' => 'Staff car park', 'active' => true, 'position' => 2]);
        $this->get(route('gritting.index'))->assertSee('value="'.$path->id.'" checked', false);

        $this->from(route('gritting.index'))->followingRedirects()->post(route('gritting.runs.store'), ['salt_kg' => 50])
            ->assertSee('Tick the areas you gritted.')
            ->assertDontSee('value="'.$path->id.'" checked', false)->assertDontSee('value="'.$carPark->id.'" checked', false);

        $this->from(route('gritting.index'))->followingRedirects()->post(route('gritting.runs.store'), ['areas' => [$carPark->id], 'salt_kg' => 50, 'done_at' => now()->addHour()->format('Y-m-d\TH:i')])
            ->assertSee('The round can’t be in the future.')
            ->assertDontSee('value="'.$path->id.'" checked', false)->assertSee('value="'.$carPark->id.'" checked', false);
    }
}
