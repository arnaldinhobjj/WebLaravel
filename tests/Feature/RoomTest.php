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

    public function test_weekly_bookings_skip_taken_weeks_and_cancel_together(): void
    {
        $this->travelTo('2026-12-07 08:00:00');
        $me = User::factory()->withPermissions('rooms.view', 'rooms.book')->create();
        $other = User::factory()->create(['name' => 'Sam Okafor']);
        $room = Room::factory()->create(['name' => 'Boardroom']);
        RoomBooking::create(['room_id' => $room->id, 'user_id' => $other->id, 'title' => 'Budget', 'starts_at' => '2026-12-15 09:30', 'ends_at' => '2026-12-15 11:00']);

        $this->actingAs($me)->post(route('rooms.bookings.store'), ['room_id' => $room->id, 'title' => 'Safety meeting', 'date' => '2026-12-08', 'from' => '09:00', 'to' => '10:00', 'weeks' => 4])
            ->assertSessionHas('status', 'Booked Boardroom, Tue 8 Dec 09:00–10:00 and 2 more weeks. Skipped Tue 15 Dec (booked by Sam Okafor).');
        $series = RoomBooking::where('title', 'Safety meeting')->orderBy('starts_at')->get();
        $this->assertSame(['2026-12-08', '2026-12-22', '2026-12-29'], $series->map(fn (RoomBooking $booking): string => $booking->starts_at->toDateString())->all());
        $this->assertCount(1, $series->pluck('series_id')->unique());

        $this->post(route('rooms.bookings.store'), ['room_id' => $room->id, 'title' => 'Clash', 'date' => '2026-12-22', 'from' => '09:00', 'to' => '10:00', 'weeks' => 2])
            ->assertSessionHasErrors(['from' => 'Boardroom is already booked at that time every one of those weeks.']);
        $this->post(route('rooms.bookings.store'), ['room_id' => $room->id, 'title' => 'Too long', 'date' => '2026-12-09', 'from' => '09:00', 'to' => '10:00', 'weeks' => 13])->assertSessionHasErrors('weeks');

        $this->delete(route('rooms.bookings.destroy', [$series[1], 'series' => 1]))->assertSessionHas('status', 'Cancelled Safety meeting in Boardroom, 2 bookings.');
        $this->assertSame(['2026-12-08'], RoomBooking::where('title', 'Safety meeting')->get()->map(fn (RoomBooking $booking): string => $booking->starts_at->toDateString())->all());
    }
}
