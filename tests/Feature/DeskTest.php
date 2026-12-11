<?php

namespace Tests\Feature;

use App\Models\Desk;
use App\Models\DeskBooking;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeskTest extends TestCase
{
    use RefreshDatabase;

    public function test_people_book_one_desk_a_day_and_a_desk_takes_one_booking(): void
    {
        $this->travelTo('2026-12-09 09:00:00');
        $manager = User::factory()->withPermissions('desks.view', 'desks.book', 'desks.edit')->create();
        $priya = User::factory()->create(['name' => 'Priya Natarajan']);
        $tom = User::factory()->create(['name' => 'Tom Achebe']);

        $this->actingAs($manager)->post(route('desks.store'), ['code' => 'c1-01', 'features' => 'Two monitors'])->assertSessionHas('status', 'Added desk C1-01.');
        $this->post(route('desks.store'), ['code' => 'C1-02']);
        [$one, $two] = Desk::orderBy('code')->get()->all();

        $this->actingAs($priya)->post(route('desks.book', $one), ['date' => '2026-12-10'])->assertSessionHas('status', 'Booked C1-01 for Thursday 10 Dec.');
        $this->post(route('desks.book', $two), ['date' => '2026-12-10'])->assertSessionHasErrors(['date' => 'You already have a desk that day; cancel it first.']);
        $this->post(route('desks.book', $two), ['date' => '2026-12-08'])->assertSessionHasErrors(['date' => 'That day has gone.']);
        $this->post(route('desks.book', $two), ['date' => '2026-12-30'])->assertSessionHasErrors('date');
        $this->post(route('desks.book', $two), ['date' => '2026-12-12'])->assertSessionHasErrors(['date' => 'Desks can’t be booked at weekends.']);
        $this->actingAs($tom)->post(route('desks.book', $one), ['date' => '2026-12-10'])->assertSessionHasErrors(['date' => 'Someone has just booked C1-01 for that day.']);

        $this->get(route('desks.index', ['date' => '2026-12-10']))->assertOk()->assertSee('Priya Natarajan')->assertSee('1 free');
        $booking = DeskBooking::sole();
        $this->delete(route('desks.cancel', $booking))->assertForbidden();

        $this->actingAs($manager)->post(route('desks.toggle', $one))->assertSessionHas('status', 'C1-01 is out of use. Cancelled 1 booking.');
        $this->actingAs($tom)->post(route('desks.book', $one), ['date' => '2026-12-11'])->assertStatus(422);
        $this->post(route('desks.book', $two), ['date' => '2026-12-11'])->assertSessionHasNoErrors();
        $this->delete(route('desks.cancel', DeskBooking::sole()))->assertSessionHas('status', 'Cancelled C1-02 on Fri 11 Dec.');
        $this->post(route('desks.store'), ['code' => 'C1-03'])->assertForbidden();
    }
}
