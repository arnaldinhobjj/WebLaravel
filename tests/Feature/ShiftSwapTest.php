<?php

namespace Tests\Feature;

use App\Models\Shift;
use App\Models\ShiftSwap;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ShiftSwapTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_shift_is_offered_taken_and_moved_once_a_planner_approves(): void
    {
        $this->travelTo('2026-12-10 09:00:00');
        $tom = User::factory()->create(['name' => 'Tom Achebe']);
        $sam = User::factory()->create(['name' => 'Sam Okafor']);
        $priya = User::factory()->create(['name' => 'Priya Natarajan']);
        $shift = Shift::create(['user_id' => $tom->id, 'starts_at' => '2026-12-14 06:00', 'ends_at' => '2026-12-14 14:00']);
        $samsShift = Shift::create(['user_id' => $sam->id, 'starts_at' => '2026-12-14 12:00', 'ends_at' => '2026-12-14 20:00']);
        $past = Shift::create(['user_id' => $tom->id, 'starts_at' => '2026-12-09 06:00', 'ends_at' => '2026-12-09 14:00']);

        $this->actingAs($tom)->post(route('shift-swaps.store'), ['shift_id' => $past->id])
            ->assertSessionHasErrors(['shift_id' => 'Pick one of your shifts that hasn’t started yet.'], errorBag: 'offer');
        $this->post(route('shift-swaps.store'), ['shift_id' => $samsShift->id])
            ->assertSessionHasErrors(['shift_id' => 'Pick one of your shifts that hasn’t started yet.'], errorBag: 'offer');
        $this->post(route('shift-swaps.store'), ['shift_id' => $shift->id, 'reason' => 'Hospital appointment'])
            ->assertSessionHas('status', 'Offered to anyone who can take it. It stays your shift until a rota planner approves the swap.');
        $this->post(route('shift-swaps.store'), ['shift_id' => $shift->id])
            ->assertSessionHasErrors(['shift_id' => 'You’ve already offered this shift.'], errorBag: 'offer');
        $swap = ShiftSwap::sole();
        $this->post(route('shift-swaps.take', $swap))->assertForbidden();

        $this->actingAs($sam)->get(route('shift-swaps.index'))->assertOk()->assertSeeInOrder(['Mon 14 Dec', 'Tom Achebe', 'Hospital appointment', 'Take it']);
        $this->post(route('shift-swaps.take', $swap))->assertSessionHasErrors(['shift_id' => 'Sam Okafor already has a shift that overlaps it.'], errorBag: 'take');
        $samsShift->delete();
        $this->post(route('shift-swaps.take', $swap))->assertSessionHas('status', 'You’ve taken it. A rota planner will approve the swap.');
        $this->actingAs($priya)->post(route('shift-swaps.take', $swap))->assertForbidden();
        $this->post(route('shift-swaps.decide', $swap), ['decision' => 'approved'])->assertForbidden();

        $planner = User::factory()->withPermissions('shifts.view', 'shifts.edit')->create();
        $this->actingAs($planner)->get(route('shift-swaps.index', ['tab' => 'approve']))->assertOk()->assertSeeInOrder(['Tom Achebe', 'Sam Okafor', 'Taken, waiting for approval']);
        $this->post(route('shift-swaps.decide', $swap), ['decision' => 'declined'])
            ->assertSessionHasErrors(['decision_note' => 'Say why, so they both know.'], errorBag: 'decision'.$swap->id);
        $this->post(route('shift-swaps.decide', $swap), ['decision' => 'approved'])->assertSessionHas('status', 'Approved. The shift is now Sam Okafor’s.');
        $this->assertSame([$sam->id, 'approved'], [$shift->fresh()->user_id, $swap->fresh()->status]);
        $this->assertSame(['Shift swap approved: Mon 14 Dec — The shift is now Sam Okafor’s.'], $tom->notifications->map(fn ($bell): string => $bell->data['title'].' — '.$bell->data['detail'])->all());
        $this->assertCount(1, $sam->notifications);
        $this->assertCount(0, $planner->notifications);
        $this->post(route('shift-swaps.decide', $swap), ['decision' => 'approved'])->assertStatus(409);
    }

    public function test_an_offer_to_one_person_is_only_for_them_and_can_be_withdrawn(): void
    {
        $this->travelTo('2026-12-10 09:00:00');
        $tom = User::factory()->create();
        $sam = User::factory()->create();
        $shift = Shift::create(['user_id' => $tom->id, 'starts_at' => '2026-12-14 06:00', 'ends_at' => '2026-12-14 14:00']);
        $swap = ShiftSwap::create(['shift_id' => $shift->id, 'from_user_id' => $tom->id, 'offered_to_id' => $sam->id, 'status' => 'offered']);

        $this->actingAs(User::factory()->create())->post(route('shift-swaps.take', $swap))->assertForbidden();
        $this->post(route('shift-swaps.cancel', $swap))->assertForbidden();
        $this->actingAs($tom)->post(route('shift-swaps.cancel', $swap))->assertSessionHas('status', 'Offer withdrawn. The shift stays yours.');
        $this->actingAs($sam)->post(route('shift-swaps.take', $swap))->assertForbidden();
        $this->assertSame([$tom->id, 'cancelled'], [$shift->fresh()->user_id, $swap->fresh()->status]);
    }

    public function test_two_planners_approving_overlapping_swaps_to_one_person_cannot_both_succeed(): void
    {
        $this->travelTo('2026-12-10 09:00:00');
        $tom = User::factory()->create(['name' => 'Tom Achebe']);
        $priya = User::factory()->create(['name' => 'Priya Natarajan']);
        $sam = User::factory()->create(['name' => 'Sam Okafor']);
        $planner = User::factory()->withPermissions('shifts.view', 'shifts.edit')->create();
        $early = Shift::create(['user_id' => $tom->id, 'starts_at' => '2026-12-14 06:00', 'ends_at' => '2026-12-14 14:00']);
        $late = Shift::create(['user_id' => $priya->id, 'starts_at' => '2026-12-14 12:00', 'ends_at' => '2026-12-14 20:00']);
        ShiftSwap::create(['shift_id' => $early->id, 'from_user_id' => $tom->id, 'taken_by_id' => $sam->id, 'status' => 'taken']);
        $second = ShiftSwap::create(['shift_id' => $late->id, 'from_user_id' => $priya->id, 'taken_by_id' => $sam->id, 'status' => 'taken']);

        // The other planner's approval lands just after this one has checked Sam is free.
        $done = false;
        DB::connection($late->getConnectionName())->listen(function ($query) use (&$done, $early, $sam): void {
            if (! $done && str_contains($query->sql, 'exists') && str_contains($query->sql, 'shifts')) {
                $done = true;
                Shift::query()->whereKey($early->id)->toBase()->update(['user_id' => $sam->id]);
            }
        });

        $this->actingAs($planner)->post(route('shift-swaps.decide', $second), ['decision' => 'approved'])
            ->assertSessionHasErrors(['shift_id' => 'Sam Okafor already has a shift that overlaps it.'], errorBag: 'decision'.$second->id);
        $this->assertTrue($done);
        $this->assertSame([$priya->id, 'taken'], [$late->fresh()->user_id, $second->fresh()->status]);
    }

    public function test_a_swap_that_changes_while_someone_acts_on_it_is_not_overwritten(): void
    {
        $this->travelTo('2026-12-10 09:00:00');
        $tom = User::factory()->create(['name' => 'Tom Achebe']);
        $sam = User::factory()->create(['name' => 'Sam Okafor']);
        $priya = User::factory()->create(['name' => 'Priya Natarajan']);
        $planner = User::factory()->withPermissions('shifts.view', 'shifts.edit')->create();
        $shift = Shift::create(['user_id' => $tom->id, 'starts_at' => '2026-12-14 06:00', 'ends_at' => '2026-12-14 14:00']);
        $swap = ShiftSwap::create(['shift_id' => $shift->id, 'from_user_id' => $tom->id, 'status' => 'offered']);

        // Another request changes the row after this one has loaded it.
        $meanwhile = function (array $changes) use ($swap): void {
            $done = false;
            ShiftSwap::retrieved(function (ShiftSwap $loaded) use (&$done, $changes, $swap): void {
                if (! $done && $loaded->id === $swap->id) {
                    $done = true;
                    ShiftSwap::query()->whereKey($swap->id)->toBase()->update($changes);
                }
            });
        };

        $meanwhile(['taken_by_id' => $priya->id, 'status' => 'taken']);
        $this->actingAs($sam)->post(route('shift-swaps.take', $swap))->assertStatus(409);
        $this->assertSame([$priya->id, 'taken'], [$swap->fresh()->taken_by_id, $swap->fresh()->status]);

        ShiftSwap::flushEventListeners();
        $meanwhile(['status' => 'cancelled']);
        $this->actingAs($planner)->post(route('shift-swaps.decide', $swap), ['decision' => 'approved'])->assertStatus(409);
        $this->assertSame([$tom->id, 'cancelled'], [$shift->fresh()->user_id, $swap->fresh()->status]);
        $this->assertCount(0, $priya->notifications);
    }
}
