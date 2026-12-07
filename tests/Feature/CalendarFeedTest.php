<?php

namespace Tests\Feature;

use App\Models\LeaveRequest;
use App\Models\Room;
use App\Models\RoomBooking;
use App\Models\Shift;
use App\Models\User;
use App\Support\IcsCalendar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CalendarFeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_private_link_serves_the_persons_shifts_leave_and_bookings_until_it_is_reset(): void
    {
        $this->travelTo('2026-12-07 10:00:00');
        $tom = User::factory()->withPermissions('shifts.view', 'leave.view', 'rooms.view')->create(['name' => 'Tom Achebe']);
        $sam = User::factory()->create();
        Shift::factory()->create(['user_id' => $tom->id, 'starts_at' => '2026-12-08 06:00', 'ends_at' => '2026-12-08 14:00', 'position' => 'Gatehouse']);
        Shift::factory()->create(['user_id' => $sam->id, 'starts_at' => '2026-12-08 06:00', 'ends_at' => '2026-12-08 14:00', 'position' => 'Not Toms']);
        LeaveRequest::factory()->create(['user_id' => $tom->id, 'status' => 'approved', 'starts_on' => '2026-12-21', 'ends_on' => '2026-12-23', 'days' => 3]);
        LeaveRequest::factory()->create(['user_id' => $tom->id, 'status' => 'pending', 'starts_on' => '2027-01-11', 'ends_on' => '2027-01-11', 'days' => 1]);
        RoomBooking::create(['room_id' => Room::factory()->create(['name' => 'Board room'])->id, 'user_id' => $tom->id, 'title' => 'Safety, weekly; review', 'starts_at' => '2026-12-09 09:00', 'ends_at' => '2026-12-09 10:00']);

        $this->actingAs($tom)->get(route('calendar.index'))->assertSee('Get my link');
        $this->post(route('calendar.feed.reset'))->assertSessionHas('status', 'Your subscription link is ready.');
        $token = $tom->fresh()->calendar_token;
        $this->assertSame(48, strlen($token));
        $this->get(route('calendar.index'))->assertSee(route('calendar.feed', $token));

        auth()->logout();
        $feed = $this->get(route('calendar.feed', $token))->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=utf-8')->getContent();
        $this->assertStringContainsString("SUMMARY:Shift: Gatehouse\r\n", $feed);
        $this->assertStringContainsString("DTSTART:20261208T060000Z\r\n", $feed);
        $this->assertStringContainsString("DTSTART;VALUE=DATE:20261221\r\nDTEND;VALUE=DATE:20261224\r\nSUMMARY:Annual leave", $feed);
        $this->assertStringContainsString('SUMMARY:Safety\, weekly\; review', $feed);
        $this->assertStringContainsString('LOCATION:Board room', $feed);
        $this->assertStringNotContainsString('Not Toms', $feed);
        $this->assertSame(1, substr_count($feed, 'SUMMARY:Annual leave'));

        $this->actingAs($tom)->post(route('calendar.feed.reset'))->assertSessionHas('status', 'New link made. The old one no longer works, so subscribe again with this one.');
        $this->get(route('calendar.feed', $token))->assertNotFound();
        $this->delete(route('calendar.feed.destroy'));
        $this->assertNull($tom->fresh()->calendar_token);
    }

    public function test_long_lines_are_folded_without_splitting_characters(): void
    {
        $line = 'SUMMARY:'.str_repeat('é', 60);
        $folded = IcsCalendar::fold($line);

        $this->assertSame($line, str_replace("\r\n ", '', $folded));
        foreach (explode("\r\n", $folded) as $part) {
            $this->assertLessThanOrEqual(75, strlen($part));
            $this->assertTrue(mb_check_encoding(ltrim($part), 'UTF-8'));
        }
    }
}
