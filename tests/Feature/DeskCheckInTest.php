<?php

namespace Tests\Feature;

use App\Models\Desk;
use App\Models\DeskBooking;
use App\Models\User;
use App\Support\DeskRelease;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeskCheckInTest extends TestCase
{
    use RefreshDatabase;

    private Desk $desk;

    private User $priya;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-16 08:30:00');
        $this->desk = Desk::create(['code' => 'C1-01']);
        $this->priya = User::factory()->create(['name' => 'Priya Natarajan']);
    }

    public function test_people_check_in_to_their_own_booking_on_its_day(): void
    {
        $today = DeskBooking::create(['desk_id' => $this->desk->id, 'user_id' => $this->priya->id, 'booked_on' => today()]);
        $tomorrow = DeskBooking::create(['desk_id' => $this->desk->id, 'user_id' => $this->priya->id, 'booked_on' => today()->addDay()]);

        $this->actingAs(User::factory()->create())->post(route('desks.check-in', $today))->assertForbidden();
        $this->actingAs($this->priya)->post(route('desks.check-in', $tomorrow))->assertSessionHasErrors('date');
        $this->post(route('desks.check-in', $today))->assertSessionHas('status', 'Checked in to C1-01.');

        $this->assertSame('08:30', $today->fresh()->checked_in_at->format('H:i'));
        $this->assertNull($tomorrow->fresh()->checked_in_at);
        $this->get(route('desks.here', $this->desk))->assertSee('You’re checked in');
    }

    public function test_the_desk_qr_page_books_and_checks_in_a_free_desk(): void
    {
        $this->actingAs($this->priya)->get(route('desks.here', $this->desk))->assertOk()->assertSee('Book and check in')->assertDontSee('QR code for this desk');

        $this->post(route('desks.book', $this->desk), ['date' => today()->toDateString(), 'here' => '1'])
            ->assertRedirect(route('desks.here', $this->desk))
            ->assertSessionHas('status', 'Booked and checked in to C1-01.');
        $this->assertNotNull(DeskBooking::sole()->checked_in_at);

        $manager = User::factory()->withPermissions('desks.view', 'desks.edit')->create();
        $this->actingAs($manager)->get(route('desks.here', $this->desk))->assertSee('QR code for this desk')->assertSee('Booked today by');
    }

    public function test_no_shows_are_freed_at_the_release_time_and_told(): void
    {
        $manager = User::factory()->withPermissions('desks.view', 'desks.edit')->create();
        $this->actingAs($manager)->put(route('desks.release'), ['release_at' => '10:00'])
            ->assertSessionHas('status', 'Desks nobody has checked in to by 10:00 are freed for others.');
        $this->put(route('desks.release'), ['release_at' => '03:00'])->assertSessionHasErrors('release_at');

        $other = Desk::create(['code' => 'C1-02']);
        $late = Desk::create(['code' => 'C1-03']);
        $noShow = DeskBooking::create(['desk_id' => $this->desk->id, 'user_id' => $this->priya->id, 'booked_on' => today()]);
        $here = DeskBooking::create(['desk_id' => $other->id, 'user_id' => $manager->id, 'booked_on' => today()]);
        $here->forceFill(['checked_in_at' => now()])->save();
        $nextWeek = DeskBooking::create(['desk_id' => $this->desk->id, 'user_id' => $this->priya->id, 'booked_on' => today()->addWeek()]);

        $this->artisan('desks:release-no-shows')->assertSuccessful();
        $this->assertSame(3, DeskBooking::count());

        $this->travelTo('2026-12-16 10:05:00');
        $bookedAfter = DeskBooking::create(['desk_id' => $late->id, 'user_id' => User::factory()->create()->id, 'booked_on' => today()]);
        $this->artisan('desks:release-no-shows')->expectsOutput('Freed 1 desk.')->assertSuccessful();

        $this->assertModelMissing($noShow);
        $this->assertModelExists($here);
        $this->assertModelExists($nextWeek);
        $this->assertModelExists($bookedAfter);
        $this->assertSame('Your desk C1-01 was freed', $this->priya->notifications()->sole()->data['title']);
    }

    public function test_nothing_is_freed_when_release_is_off(): void
    {
        DeskRelease::save(null);
        DeskBooking::create(['desk_id' => $this->desk->id, 'user_id' => $this->priya->id, 'booked_on' => today()]);
        $this->travelTo('2026-12-16 16:00:00');

        $this->artisan('desks:release-no-shows')->assertSuccessful();
        $this->assertSame(1, DeskBooking::count());
    }
}
