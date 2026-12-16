<?php

namespace Tests\Feature;

use App\Models\Desk;
use App\Models\DeskBooking;
use App\Models\FloorPlan;
use App\Models\Room;
use App\Models\StoredFile;
use App\Models\User;
use App\Services\Files\FileStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FloorPlanTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('files');
        $this->travelTo('2026-12-16 09:00:00');
    }

    public function test_a_desk_manager_uploads_a_plan_and_pins_desks_and_rooms(): void
    {
        $manager = User::factory()->withPermissions('desks.view', 'desks.edit')->create();
        $desk = Desk::create(['code' => 'C-14']);
        $room = Room::create(['name' => 'Boardroom']);

        $this->actingAs($manager)->post(route('floor-plans.store'), ['name' => 'First floor', 'image' => UploadedFile::fake()->image('floor.png', 800, 500)])
            ->assertSessionHasNoErrors();
        $plan = FloorPlan::sole();
        $this->assertSame('floor_plan', StoredFile::sole()->attachable_type);

        $this->post(route('floor-plans.place', $plan), ['place' => "desk-{$desk->id}", 'x' => '25.456', 'y' => '40'])->assertSessionHasNoErrors();
        $this->post(route('floor-plans.place', $plan), ['place' => "room-{$room->id}", 'x' => '80', 'y' => '10'])->assertSessionHasNoErrors();
        $this->post(route('floor-plans.place', $plan), ['place' => "desk-{$desk->id}", 'x' => '120', 'y' => '40'])->assertSessionHasErrors('x');

        $this->assertSame([$plan->id, 25.46, 40.0], [(int) $desk->fresh()->floor_plan_id, (float) $desk->fresh()->map_x, (float) $desk->fresh()->map_y]);
        $this->get(route('floor-plans.show', ['floorPlan' => $plan, 'edit' => 1]))->assertOk()->assertSee('data-floor-plan-canvas', false)->assertSee('Take off the plan');

        $this->post(route('floor-plans.place', $plan), ['place' => "room-{$room->id}", 'remove' => '1']);
        $this->assertNull($room->fresh()->floor_plan_id);
    }

    public function test_people_book_a_free_desk_from_the_plan(): void
    {
        $plan = FloorPlan::factory()->create();
        app(FileStore::class)->attach(User::factory()->create(), 'floor_plan', (string) $plan->id, UploadedFile::fake()->image('plan.png', 400, 300));
        $free = Desk::create(['code' => 'A-1']);
        $taken = Desk::create(['code' => 'A-2']);
        $free->forceFill(['floor_plan_id' => $plan->id, 'map_x' => 10, 'map_y' => 10])->save();
        $taken->forceFill(['floor_plan_id' => $plan->id, 'map_x' => 20, 'map_y' => 10])->save();
        $other = User::factory()->create(['name' => 'Olu Other']);
        DeskBooking::create(['desk_id' => $taken->id, 'user_id' => $other->id, 'booked_on' => today()]);

        $person = User::factory()->withPermissions('desks.view', 'desks.book')->create();
        $this->actingAs($person)->get(route('floor-plans.show', $plan))
            ->assertOk()
            ->assertSee('Desk A-1: free. Book it')
            ->assertSee('Desk A-2: booked by Olu Other')
            ->assertDontSee('data-floor-plan-canvas', false);
        $this->get(route('floor-plans.show', ['floorPlan' => $plan, 'edit' => 1]))->assertDontSee('data-floor-plan-canvas', false);

        $this->post(route('desks.book', $free), ['date' => today()->toDateString(), 'floor_plan' => $plan->id])
            ->assertRedirect(route('floor-plans.show', ['floorPlan' => $plan, 'date' => today()->toDateString()]));
        $this->assertTrue(DeskBooking::where('desk_id', $free->id)->where('user_id', $person->id)->exists());

        $this->post(route('floor-plans.place', $plan), ['place' => "desk-{$free->id}", 'x' => 5, 'y' => 5])->assertForbidden();
        $this->post(route('floor-plans.store'), ['name' => 'Mine'])->assertForbidden();
    }
}
