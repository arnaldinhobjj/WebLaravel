<?php

namespace Tests\Feature;

use App\Models\Building;
use App\Models\Desk;
use App\Models\DeskBooking;
use App\Models\Room;
use App\Models\RoomBooking;
use App\Models\Tag;
use App\Models\User;
use App\Models\Whereabouts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SpaceReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_report_measures_desks_rooms_and_days_in_over_working_days(): void
    {
        $this->travelTo('2026-12-10 09:00:00');
        $manager = User::factory()->withPermissions('reports.space')->create();
        $other = User::factory()->create();
        $third = User::factory()->create();
        $office = Building::factory()->create(['name' => 'Building C']);
        $a1 = Desk::create(['code' => 'A1', 'building_id' => $office->id]);
        $a2 = Desk::create(['code' => 'A2', 'building_id' => $office->id]);
        Desk::create(['code' => 'B1', 'building_id' => $office->id, 'out_of_use' => true]);
        Desk::create(['code' => 'C1']);
        foreach ([[$a1, '2026-12-07', $other], [$a1, '2026-12-08', $other], [$a2, '2026-12-07', $third], [$a1, '2026-12-05', $other], [$a2, '2026-12-10', $third]] as [$desk, $day, $booker]) {
            DeskBooking::create(['desk_id' => $desk->id, 'user_id' => $booker->id, 'booked_on' => $day]);
        }
        $boardroom = Room::factory()->create(['name' => 'Boardroom', 'building_id' => $office->id, 'capacity' => 10]);
        Room::factory()->create(['name' => 'Quiet room', 'capacity' => 2]);
        RoomBooking::create(['room_id' => $boardroom->id, 'user_id' => $other->id, 'title' => 'Board', 'starts_at' => '2026-12-07 07:00', 'ends_at' => '2026-12-07 10:00']);
        RoomBooking::create(['room_id' => $boardroom->id, 'user_id' => $other->id, 'title' => 'Late', 'starts_at' => '2026-12-08 17:00', 'ends_at' => '2026-12-08 19:00']);
        Whereabouts::create(['user_id' => $manager->id, 'on_date' => '2026-12-07', 'status' => 'office']);
        Whereabouts::create(['user_id' => $other->id, 'on_date' => '2026-12-07', 'status' => 'office']);
        Whereabouts::create(['user_id' => $other->id, 'on_date' => '2026-12-08', 'status' => 'home']);

        $this->actingAs($manager)->get(route('reports.space'))->assertOk()
            ->assertSee('12 Nov to 9 Dec 2026: 20 working days.')
            ->assertSeeInOrder(['Desks used', '5%', 'of 3 desks', 'Busiest day', '2 of 3', 'desks booked on Mon 7 Dec', 'Never booked', '1', 'Rooms used', '1%'])
            ->assertSeeInOrder(['Monday', '0.5', 'Tuesday', '0.3', 'Wednesday', '0', 'People who said they’d be in the office: Mon 0.5, Tue 0, Wed 0, Thu 0, Fri 0.'])
            ->assertSeeInOrder(['Building C', '2', '3', '8%', 'Not in a building', '1', '0', '0%', 'Never booked: C1.'])
            ->assertSeeInOrder(['Boardroom', 'Building C', '10', '2', '3', '2%', 'Quiet room', '—', '2', '0', '0', '0%']);

        $csv = $this->get(route('reports.space.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString("\"Building C desks\",\"Building C\",Desks,2,3,8\n", $csv);
        $this->assertStringContainsString("Boardroom,\"Building C\",Room,10,2,2\n", $csv);
    }

    public function test_only_people_with_the_report_permission_see_it(): void
    {
        Tag::everyone()->update(['permissions' => []]);
        $this->actingAs(User::factory()->create())->get(route('reports.space'))->assertForbidden();
        $this->get(route('reports.space.export'))->assertForbidden();
    }
}
