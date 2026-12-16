<?php

namespace Tests\Feature;

use App\Models\Room;
use App\Models\RoomBooking;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoomDisplayTest extends TestCase
{
    use RefreshDatabase;

    private Room $room;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-16 10:15:00');
        $this->room = Room::factory()->create(['name' => 'Boardroom']);
        $this->manager = User::factory()->withPermissions('rooms.view', 'rooms.edit')->create();
    }

    public function test_a_manager_makes_a_display_link_and_only_the_newest_works(): void
    {
        $this->actingAs($this->manager)->post(route('rooms.display.set-up', $this->room))->assertSessionHas('display_link');
        $first = session('display_link');
        $this->get($first)->assertOk()->assertSee('Boardroom');

        $this->post(route('rooms.display.set-up', $this->room));
        $second = session('display_link');
        $this->get($first)->assertNotFound();
        $this->get($second)->assertOk();

        $this->delete(route('rooms.display.turn-off', $this->room));
        $this->get($second)->assertNotFound();
        $this->assertArrayNotHasKey('display_token', $this->room->fresh()->toArray());

        $this->actingAs(User::factory()->withPermissions('rooms.view')->create())->post(route('rooms.display.set-up', $this->room))->assertForbidden();
    }

    public function test_the_screen_shows_busy_until_the_end_of_back_to_back_meetings(): void
    {
        $this->actingAs($this->manager)->post(route('rooms.display.set-up', $this->room));
        $link = session('display_link');
        foreach ([['Stand-up', '10:00', '10:30'], ['Planning', '10:30', '11:30'], ['Review', '14:00', '15:00'], ['Yesterday', '-1 day 10:00', '-1 day 11:00']] as [$title, $from, $to]) {
            RoomBooking::create(['room_id' => $this->room->id, 'user_id' => $this->manager->id, 'title' => $title, 'starts_at' => today()->modify($from), 'ends_at' => today()->modify($to)]);
        }
        RoomBooking::create(['room_id' => Room::factory()->create()->id, 'user_id' => $this->manager->id, 'title' => 'Other room', 'starts_at' => today()->setTime(12, 0), 'ends_at' => today()->setTime(13, 0)]);

        $this->get($link)->assertOk()
            ->assertSee('Busy')->assertSee('Stand-up')->assertSee('Until 11:30')
            ->assertSeeInOrder(['Later today', '10:30–11:30', 'Planning', '14:00–15:00', 'Review'])
            ->assertDontSee('Other room')->assertDontSee('Yesterday');

        $this->travelTo('2026-12-16 12:00:00');
        $this->get($link)->assertSee('Free')->assertSee('Until 14:00');

        $this->travelTo('2026-12-16 16:00:00');
        $this->get($link)->assertSee('For the rest of the day')->assertSee('Nothing else booked.');
    }
}
