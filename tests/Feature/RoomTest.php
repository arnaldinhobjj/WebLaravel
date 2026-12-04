<?php

namespace Tests\Feature;

use App\Models\Room;
use App\Models\RoomBooking;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoomTest extends TestCase
{
    use RefreshDatabase;

    public function test_rooms_are_booked_without_double_booking_and_cancelled_by_their_owner(): void
    {
        $this->travelTo('2026-12-04 10:00:00');
        $alex = User::factory()->withPermissions('rooms.view', 'rooms.book')->create(['name' => 'Alex Morgan']);
        $tom = User::factory()->withPermissions('rooms.view', 'rooms.book')->create(['name' => 'Tom Achebe']);
        $board = Room::factory()->create(['name' => 'Board room', 'capacity' => 12]);
        $fields = ['room_id' => $board->id, 'title' => 'Safety meeting', 'date' => '2026-12-07', 'from' => '09:00', 'to' => '10:30'];

        $this->actingAs($alex)->post(route('rooms.bookings.store'), $fields)->assertSessionHas('status', 'Booked Board room, Mon 7 Dec 09:00–10:30.');
        $this->actingAs($tom)->post(route('rooms.bookings.store'), [...$fields, 'from' => '10:00', 'to' => '11:00'])
            ->assertSessionHasErrors(['from' => 'Board room is booked 09:00–10:30 by Alex Morgan.']);
        $this->post(route('rooms.bookings.store'), [...$fields, 'title' => 'Toolbox talk', 'from' => '10:30', 'to' => '11:00'])->assertSessionHasNoErrors();
        $this->post(route('rooms.bookings.store'), [...$fields, 'date' => '2026-12-04', 'from' => '08:00', 'to' => '09:00'])->assertSessionHasErrors(['from' => 'That time has already gone.']);
        $this->post(route('rooms.bookings.store'), [...$fields, 'from' => '12:10', 'to' => '13:00'])->assertSessionHasErrors('from');
        $this->post(route('rooms.bookings.store'), [...$fields, 'from' => '12:00', 'to' => '11:00'])->assertSessionHasErrors(['to' => 'It has to end after it starts.']);

        $this->get(route('rooms.index', ['date' => '2026-12-07']))->assertSee('Safety meeting')->assertSee('Toolbox talk')->assertSee('Alex Morgan');
        $this->get(route('calendar.index', ['month' => '2026-12']))->assertSee('10:30 Toolbox talk')->assertDontSee('Safety meeting');

        $alexs = RoomBooking::where('title', 'Safety meeting')->sole();
        $this->delete(route('rooms.bookings.destroy', $alexs))->assertForbidden();
        $this->actingAs($alex)->delete(route('rooms.bookings.destroy', $alexs))->assertSessionHas('status', 'Cancelled Safety meeting in Board room.');
        $this->assertModelMissing($alexs);

        $this->delete(route('rooms.destroy', $board))->assertForbidden();
        Tag::everyone()->update(['permissions' => []]);
        $this->actingAs(User::factory()->withPermissions('rooms.view')->create())->post(route('rooms.bookings.store'), $fields)->assertForbidden();
    }

    public function test_rooms_are_kept_while_they_have_bookings_to_come(): void
    {
        $this->travelTo('2026-12-04 10:00:00');
        $facilities = User::factory()->withPermissions('rooms.view', 'rooms.create', 'rooms.edit', 'rooms.delete')->create();

        $this->actingAs($facilities)->post(route('rooms.store'), ['name' => 'Training room', 'capacity' => 20, 'features' => 'Screen'])->assertSessionHasNoErrors();
        $room = Room::sole();
        $this->post(route('rooms.store'), ['name' => 'Training room'])->assertSessionHasErrors(['name' => 'There is already a room with this name.']);

        $booking = $room->bookings()->create(['user_id' => $facilities->id, 'title' => 'Induction', 'starts_at' => '2026-12-08 09:00', 'ends_at' => '2026-12-08 12:00']);
        $this->delete(route('rooms.destroy', $room))->assertSessionHas('status', 'Training room has bookings still to come. Cancel them first.');
        $booking->delete();
        $this->delete(route('rooms.destroy', $room))->assertRedirect(route('rooms.index'));
        $this->assertModelMissing($room);
    }
}
