<?php

namespace Tests\Feature;

use App\Models\AccessReview;
use App\Models\Building;
use App\Models\ChangeRequest;
use App\Models\CompanyEvent;
use App\Models\Desk;
use App\Models\DeskBooking;
use App\Models\EvCharger;
use App\Models\EvChargerBooking;
use App\Models\LeaveRequest;
use App\Models\OnCallWeek;
use App\Models\OneToOne;
use App\Models\Room;
use App\Models\RoomBooking;
use App\Models\Shift;
use App\Models\Tag;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleBooking;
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
        $feedUrl = session('calendar_feed_url');
        $token = basename($feedUrl, '.ics');
        $this->assertSame(48, strlen($token));
        $this->assertSame(hash('sha256', $token), $tom->fresh()->calendar_token);
        $this->get(route('calendar.index'))->assertSee($feedUrl);
        $this->get(route('calendar.index'))->assertDontSee($feedUrl)->assertSee('Your subscription link is on.');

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

    public function test_the_feed_adds_desks_cars_chargers_on_call_events_one_to_ones_reviews_and_changes(): void
    {
        $this->travelTo('2026-12-07 10:00:00');
        Tag::everyone()->update(['permissions' => []]);
        $boss = User::factory()->create(['name' => 'Helena Brandt']);
        $tom = User::factory()->withPermissions('desks.book', 'fleet.book', 'ev_charging.view', 'events.view', 'on_call.view', 'appraisals.view')
            ->create(['name' => 'Tom Achebe', 'manager_id' => $boss->id, 'calendar_token' => hash('sha256', $token = str_repeat('t', 48))]);
        $report = User::factory()->create(['name' => 'Sam Okafor', 'manager_id' => $tom->id]);

        DeskBooking::create(['desk_id' => Desk::create(['code' => 'D-12', 'building_id' => Building::factory()->create()->id])->id, 'user_id' => $tom->id, 'booked_on' => '2026-12-09']);
        VehicleBooking::create(['vehicle_id' => Vehicle::factory()->create(['registration' => 'FV21 POO', 'make_model' => 'Ford Focus'])->id, 'user_id' => $tom->id, 'starts_at' => '2026-12-10 08:00', 'ends_at' => '2026-12-10 12:00', 'purpose' => 'Site visit']);
        EvChargerBooking::create(['ev_charger_id' => EvCharger::create(['name' => 'Bay 3', 'location' => 'North yard', 'power_kw' => 7])->id, 'user_id' => $tom->id, 'starts_at' => '2026-12-11 09:00', 'ends_at' => '2026-12-11 11:00', 'registration' => 'AB12 CDE']);
        OnCallWeek::create(['week_starting' => '2026-12-14', 'user_id' => $tom->id]);
        $event = fn (string $title, array $extra = []) => CompanyEvent::create(['title' => $title, 'starts_at' => '2026-12-18 17:00', 'ends_at' => '2026-12-18 20:00', 'location' => 'Canteen', ...$extra]);
        $event('Winter party')->signups()->create(['user_id' => $tom->id, 'status' => 'going']);
        $event('Quiz night')->signups()->create(['user_id' => $tom->id, 'status' => 'waitlist']);
        $event('Cancelled walk', ['cancelled_at' => now()])->signups()->create(['user_id' => $tom->id, 'status' => 'going']);
        OneToOne::create(['user_id' => $tom->id, 'manager_id' => $boss->id, 'kind' => 'one_to_one', 'held_on' => '2026-11-20', 'manager_notes' => 'Fine', 'next_on' => '2026-12-21']);
        OneToOne::create(['user_id' => $report->id, 'manager_id' => $tom->id, 'kind' => 'one_to_one', 'held_on' => '2026-11-25', 'manager_notes' => 'Fine', 'next_on' => '2027-01-06']);
        AccessReview::create(['system' => 'Payroll', 'reviewer_id' => $tom->id, 'due_on' => '2026-12-31', 'repeat_every_months' => 3, 'status' => 'open']);
        $change = fn (string $title, string $status) => ChangeRequest::create(['title' => $title, 'system' => 'Firewall', 'kind' => 'normal', 'description' => 'Swap it', 'reason' => 'Old', 'risk' => 'low', 'impact' => 'None',
            'starts_at' => '2026-12-12 22:00', 'ends_at' => '2026-12-12 23:00', 'requested_by_id' => $tom->id, 'status' => $status]);
        $change('Firewall swap', 'approved');
        $change('Turned down change', 'rejected');

        $feed = $this->get(route('calendar.feed', $token))->assertOk()->getContent();
        $this->assertStringContainsString("DTSTART;VALUE=DATE:20261209\r\nDTEND;VALUE=DATE:20261210\r\nSUMMARY:Desk D-12", $feed);
        $this->assertStringContainsString("DTSTART:20261210T080000Z\r\nDTEND:20261210T120000Z\r\nSUMMARY:Pool car: FV21 POO · Ford Focus", $feed);
        $this->assertStringContainsString("SUMMARY:Charging: Bay 3\r\nLOCATION:North yard", $feed);
        $this->assertStringContainsString("DTSTART;VALUE=DATE:20261214\r\nDTEND;VALUE=DATE:20261221\r\nSUMMARY:On call", $feed);
        $this->assertStringContainsString("SUMMARY:Winter party\r\nLOCATION:Canteen", $feed);
        $this->assertStringNotContainsString('Quiz night', $feed);
        $this->assertStringNotContainsString('Cancelled walk', $feed);
        $this->assertStringContainsString("DTSTART;VALUE=DATE:20261221\r\nDTEND;VALUE=DATE:20261222\r\nSUMMARY:One-to-one with your manager", $feed);
        $this->assertStringContainsString("DTSTART;VALUE=DATE:20270106\r\nDTEND;VALUE=DATE:20270107\r\nSUMMARY:One-to-one with Sam Okafor", $feed);
        $this->assertStringContainsString('SUMMARY:Access review due: Payroll', $feed);
        $this->assertStringNotContainsString('Firewall swap', $feed);

        $tom->tags()->first()->update(['permissions' => [...$tom->tags()->first()->permissions, 'changes.view']]);
        $feed = $this->get(route('calendar.feed', $token))->getContent();
        $this->assertStringContainsString("DTSTART:20261212T220000Z\r\nDTEND:20261212T230000Z\r\nSUMMARY:Change: Firewall swap\r\nLOCATION:Firewall", $feed);
        $this->assertStringNotContainsString('Turned down change', $feed);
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

    public function test_bookings_and_reviews_on_the_last_day_of_the_feed_are_included(): void
    {
        $this->travelTo('2026-12-07 10:00:00');
        Tag::everyone()->update(['permissions' => []]);
        $tom = User::factory()->withPermissions('desks.book')->create(['calendar_token' => hash('sha256', $token = str_repeat('t', 48))]);
        DeskBooking::create(['desk_id' => Desk::create(['code' => 'D-12', 'building_id' => Building::factory()->create()->id])->id, 'user_id' => $tom->id, 'booked_on' => '2027-12-07']);
        AccessReview::create(['system' => 'Payroll', 'reviewer_id' => $tom->id, 'due_on' => '2027-12-07', 'repeat_every_months' => 3, 'status' => 'open']);

        $feed = $this->get(route('calendar.feed', $token))->assertOk()->getContent();
        $this->assertStringContainsString('SUMMARY:Desk D-12', $feed);
        $this->assertStringContainsString('SUMMARY:Access review due: Payroll', $feed);
    }
}
