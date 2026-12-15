<?php

namespace Tests\Feature;

use App\Models\Tag;
use App\Models\User;
use App\Models\WorkPermit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkPermitTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_permit_needs_every_precaution_and_someone_else_to_approve_it_before_it_is_closed(): void
    {
        $this->travelTo('2026-12-07 10:00:00');
        Tag::everyone()->update(['permissions' => []]);
        $tom = User::factory()->withPermissions('work_permits.view', 'work_permits.create')->create(['name' => 'Tom Achebe']);
        $manager = User::factory()->withPermissions('work_permits.view', 'work_permits.create', 'work_permits.approve')->create(['name' => 'Priya Natarajan']);
        $hotWork = WorkPermit::TYPES['hot_work']['checks'];
        $ask = ['type' => 'hot_work', 'title' => 'Weld conveyor bracket', 'location' => 'Bay 2', 'done_by' => 'Tom Achebe', 'starts_at' => '2026-12-08 08:00', 'ends_at' => '2026-12-08 16:00'];

        $this->actingAs($tom)->post(route('permits.store'), $ask + ['checks' => array_slice($hotWork, 1)])
            ->assertSessionHasErrors(['checks' => 'Tick every precaution for hot work. If one can’t be met, the work can’t go ahead.']);
        $this->post(route('permits.store'), ['starts_at' => '2026-12-06 08:00', 'checks' => $hotWork] + $ask)->assertSessionHasErrors(['starts_at' => 'A permit can’t start in the past.']);
        $this->post(route('permits.store'), ['ends_at' => '2026-12-12 08:00', 'checks' => $hotWork] + $ask)->assertSessionHasErrors(['ends_at' => 'A permit lasts at most 72 hours. Ask for another one after that.']);
        $this->post(route('permits.store'), $ask + ['checks' => $hotWork])->assertSessionHasNoErrors();
        $permit = WorkPermit::sole();
        $this->assertSame("Asked for {$permit->reference()}. Someone else has to approve it before the work starts.", session('status'));

        $this->post(route('permits.decide', $permit), ['decision' => 'approve'])->assertForbidden();
        $this->post(route('permits.close', $permit), ['area_safe' => '1'])->assertForbidden();

        $this->actingAs($manager)->get(route('approvals.index'))->assertSee($permit->reference());
        $this->post(route('permits.decide', $permit), ['decision' => 'reject'])->assertSessionHasErrors(['decision_note' => 'Say why, so they can fix it.']);
        $this->post(route('permits.decide', $permit), ['decision' => 'approve'])->assertSessionHas('status', "Approved {$permit->reference()}.");
        $this->get(route('permits.index', ['tab' => 'coming']))->assertSee('Weld conveyor bracket');

        $this->travelTo('2026-12-08 09:00:00');
        $this->actingAs($tom)->get(route('permits.index'))->assertSee('Weld conveyor bracket')->assertSee('Active');
        $this->post(route('permits.cancel', $permit))->assertForbidden();

        $this->travelTo('2026-12-08 17:00:00');
        $this->get(route('permits.show', $permit))->assertSee('Past its end, not closed');
        $this->post(route('permits.close', $permit))->assertSessionHasErrors(['area_safe' => 'Confirm the area is safe and tidy before closing it.']);
        $this->post(route('permits.close', $permit), ['area_safe' => '1', 'close_note' => 'Fire watch done'])->assertSessionHas('status', "Closed {$permit->reference()}.");
        $this->get(route('permits.index', ['tab' => 'finished']))->assertSee('Weld conveyor bracket');
        $this->get(route('permits.index', ['tab' => 'approve']))->assertSee('Active now')->assertDontSee('To approve');
    }

    public function test_the_requester_cannot_approve_their_own_permit_and_can_cancel_it_before_it_starts(): void
    {
        $this->travelTo('2026-12-07 10:00:00');
        $manager = User::factory()->withPermissions('work_permits.view', 'work_permits.create', 'work_permits.approve')->create();
        $permit = WorkPermit::factory()->create(['requested_by_id' => $manager->id]);

        $this->actingAs($manager)->post(route('permits.decide', $permit), ['decision' => 'approve'])->assertForbidden();
        $this->get(route('permits.show', $permit))->assertSee('You asked for this permit, so someone else has to approve it.');
        $this->post(route('permits.cancel', $permit))->assertSessionHas('status', "Cancelled {$permit->reference()}.");
        $this->assertSame('cancelled', $permit->fresh()->status);
    }

    public function test_a_permit_cancelled_or_closed_meanwhile_is_not_changed_again(): void
    {
        $this->travelTo('2026-12-07 10:00:00');
        $approver = User::factory()->withPermissions('work_permits.view', 'work_permits.approve', 'work_permits.edit')->create();
        $permit = WorkPermit::factory()->create();

        // Cancelled by the requester just as it is approved: it stays cancelled.
        $this->meanwhileOnceLoaded(WorkPermit::class, fn (WorkPermit $loaded) => WorkPermit::whereKey($loaded->id)->update(['status' => 'cancelled']));
        $this->actingAs($approver)->post(route('permits.decide', $permit), ['decision' => 'approve'])->assertStatus(409);
        $this->assertSame(['cancelled', null], [$permit->fresh()->status, $permit->fresh()->decided_by_id]);

        // Closed just as someone cancels it: it stays closed.
        $permit->update(['status' => 'approved']);
        $this->meanwhileOnceLoaded(WorkPermit::class, fn (WorkPermit $loaded) => WorkPermit::whereKey($loaded->id)->update(['status' => 'closed']));
        $this->post(route('permits.cancel', $permit))->assertStatus(409);
        $this->assertSame('closed', $permit->fresh()->status);
    }
}
