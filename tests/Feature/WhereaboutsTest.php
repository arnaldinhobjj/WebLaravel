<?php

namespace Tests\Feature;

use App\Models\LeaveRequest;
use App\Models\User;
use App\Models\Whereabouts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WhereaboutsTest extends TestCase
{
    use RefreshDatabase;

    public function test_people_say_where_they_are_and_leave_shows_on_its_own(): void
    {
        $this->travelTo('2026-12-09 08:00:00');
        $priya = User::factory()->create(['name' => 'Priya Natarajan']);
        $tom = User::factory()->create(['name' => 'Tom Achebe']);
        $helena = User::factory()->create(['name' => 'Helena Brandt']);
        LeaveRequest::create(['user_id' => $helena->id, 'type' => 'holiday', 'starts_on' => '2026-12-08', 'ends_on' => '2026-12-10', 'days' => 3, 'status' => 'approved']);

        $this->actingAs($priya)->put(route('whereabouts.update'), ['on_date' => '2026-12-09', 'status' => 'home', 'note' => 'In from noon'])->assertSessionHas('status', 'Saved: Working from home.');
        $this->put(route('whereabouts.update'), ['on_date' => '2026-12-09', 'status' => 'office'])->assertSessionHasNoErrors();
        $this->assertSame(1, Whereabouts::count());
        $this->put(route('whereabouts.update'), ['on_date' => '2026-12-08', 'status' => 'office'])->assertSessionHasErrors(['on_date' => 'Choose today or a day this week.']);
        $this->put(route('whereabouts.update'), ['on_date' => '2026-12-16', 'status' => 'office'])->assertSessionHasErrors('on_date');
        $this->actingAs($tom)->put(route('whereabouts.update'), ['on_date' => '2026-12-10', 'status' => 'site', 'note' => 'Warehouse B']);

        $this->get(route('whereabouts.index'))->assertOk()
            ->assertSeeInOrder(['Priya Natarajan', 'In the office', 'Helena Brandt', 'On leave', 'Tom Achebe', 'Not set']);
        $this->get(route('whereabouts.index', ['date' => '2026-12-10']))->assertSeeInOrder(['Tom Achebe', 'On another site', 'Warehouse B']);

        $this->delete(route('whereabouts.clear'), ['on_date' => '2026-12-10'])->assertSessionHas('status', 'Cleared.');
        $this->assertSame([$priya->id], Whereabouts::pluck('user_id')->all());
    }
}
