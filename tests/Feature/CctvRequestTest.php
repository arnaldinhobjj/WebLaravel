<?php

namespace Tests\Feature;

use App\Models\CctvRequest;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CctvRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_footage_is_asked_for_decided_released_and_the_copy_deleted(): void
    {
        $this->travelTo('2026-12-10 09:00:00');
        $manager = User::factory()->withPermissions('cctv.view', 'cctv.create', 'cctv.manage')->create(['name' => 'Derek Lamar']);
        $asker = User::factory()->withPermissions('cctv.view', 'cctv.create')->create(['name' => 'Helena Brandt']);
        $request = ['reason' => 'police', 'requester_name' => 'Thames Valley Police', 'cameras' => 'Car park cameras 3 and 4', 'footage_from' => '2026-12-08 22:00', 'footage_to' => '2026-12-08 23:30', 'details' => 'A van was broken into overnight.'];

        $this->actingAs($asker)->post(route('cctv.store'), [...$request, 'requester_name' => ''])->assertSessionHasErrors(['requester_name' => 'Say who is asking: the police force, the person the footage is of, or the insurer.']);
        $this->post(route('cctv.store'), [...$request, 'footage_from' => '2026-11-01 22:00', 'footage_to' => '2026-11-01 23:00'])
            ->assertSessionHasErrors(['footage_from' => 'The recorder only keeps 31 days, so footage from before 9 Nov 09:00 has been overwritten.']);
        $this->post(route('cctv.store'), [...$request, 'footage_to' => '2026-12-09 23:30'])->assertSessionHasErrors(['footage_to' => 'Ask for at most 24 hours of footage at a time.']);
        $this->post(route('cctv.store'), [...$request, 'footage_to' => '2026-12-10 10:00'])->assertSessionHasErrors('footage_to');
        $this->post(route('cctv.store'), $request)->assertSessionHas('status');
        $cctv = CctvRequest::sole();
        $this->assertSame(['CCTV request: Police request — Car park cameras 3 and 4, 8 Dec 22:00. Asked by Helena Brandt.'], $manager->notifications->map(fn ($bell): string => $bell->data['title'].' — '.$bell->data['detail'])->all());
        $this->get(route('cctv.show', $cctv))->assertOk()->assertSee('Waiting for a decision')->assertDontSee('Save decision');

        $this->actingAs($manager)->post(route('cctv.decide', $cctv), ['decision' => 'refused'])->assertSessionHasErrors(['decision_note'], errorBag: 'decision');
        $this->post(route('cctv.decide', $cctv), ['decision' => 'approved'])->assertSessionHas('status');
        $this->post(route('cctv.decide', $cctv), ['decision' => 'approved'])->assertStatus(409);
        $this->assertSame('CCTV request approved — Car park cameras 3 and 4, 8 Dec 22:00.', $asker->fresh()->notifications->first()->data['title'].' — '.$asker->fresh()->notifications->first()->data['detail']);

        $this->post(route('cctv.release', $cctv), ['released_to' => 'PC 4412 Morris', 'release_method' => 'usb'])->assertSessionHasErrors(['keep_until' => 'Say until when the copy is kept, so it gets deleted.'], errorBag: 'release');
        $this->post(route('cctv.release', $cctv), ['released_to' => 'PC 4412 Morris', 'release_method' => 'usb', 'keep_until' => '2027-01-31'])
            ->assertSessionHas('status', 'Recorded. You’ll be reminded to delete the copy after 31 Jan 2027.');
        $this->get(route('cctv.index', ['tab' => 'released']))->assertOk()->assertSeeInOrder(['Car park cameras 3 and 4', 'Police request', 'Thames Valley Police', 'Helena Brandt', 'Released'])->assertDontSee('Delete the copy');

        $this->travelTo('2027-02-02 09:00:00');
        $this->get(route('cctv.index', ['tab' => 'released']))->assertOk()->assertSeeInOrder(['Copies kept too long', '1'])->assertSee('Delete the copy');
        $this->post(route('cctv.delete-copy', $cctv))->assertSessionHas('status', 'Recorded that the copy was deleted.');
        $this->assertSame('closed', $cctv->fresh()->status);
        $this->get(route('cctv.show', $cctv))->assertOk()->assertSeeInOrder(['Copy deleted', 'Released to', 'PC 4412 Morris', 'Encrypted USB stick', 'Copy kept until', '31 Jan 2027', 'Copy deleted', '2 Feb 2027']);
    }

    public function test_a_late_decision_or_release_does_not_overwrite_what_someone_else_saved(): void
    {
        $this->travelTo('2026-12-10 09:00:00');
        $asker = User::factory()->withPermissions('cctv.view', 'cctv.create')->create();
        $this->actingAs(User::factory()->withPermissions('cctv.view', 'cctv.manage')->create());
        $cctv = CctvRequest::create(['requested_by_id' => $asker->id, 'requester_name' => 'Thames Valley Police', 'reason' => 'police', 'cameras' => 'Gate camera', 'footage_from' => '2026-12-08 22:00', 'footage_to' => '2026-12-08 23:00', 'status' => 'pending']);

        // Another manager saves their change after this request has loaded the row.
        $meanwhile = function (array $changes) use ($cctv): void {
            CctvRequest::flushEventListeners();
            $done = false;
            CctvRequest::retrieved(function (CctvRequest $loaded) use (&$done, $changes, $cctv): void {
                if (! $done && $loaded->id === $cctv->id) {
                    $done = true;
                    CctvRequest::query()->whereKey($cctv->id)->toBase()->update($changes);
                }
            });
        };

        $meanwhile(['status' => 'refused', 'decision_note' => 'Ask the force to send a formal request.']);
        $this->post(route('cctv.decide', $cctv), ['decision' => 'approved'])->assertStatus(409);
        $this->assertSame(['refused', 'Ask the force to send a formal request.'], [$cctv->fresh()->status, $cctv->fresh()->decision_note]);
        $this->assertCount(0, $asker->fresh()->notifications);

        CctvRequest::query()->whereKey($cctv->id)->toBase()->update(['status' => 'approved', 'decision_note' => null]);
        $meanwhile(['status' => 'released', 'released_to' => 'PC 4412 Morris', 'release_method' => 'usb', 'keep_until' => '2027-01-31']);
        $this->post(route('cctv.release', $cctv), ['released_to' => 'Insurer', 'release_method' => 'viewed'])->assertStatus(409);
        $this->assertSame(['released', 'PC 4412 Morris', '2027-01-31'], [$cctv->fresh()->status, $cctv->fresh()->released_to, $cctv->fresh()->keep_until->toDateString()]);
    }

    public function test_people_only_see_their_own_requests_and_footage_only_viewed_leaves_no_copy(): void
    {
        Tag::everyone()->update(['permissions' => []]);
        $manager = User::factory()->withPermissions('cctv.view', 'cctv.manage')->create();
        $asker = User::factory()->withPermissions('cctv.view', 'cctv.create')->create();
        $other = User::factory()->withPermissions('cctv.view', 'cctv.create')->create();
        $cctv = CctvRequest::create(['requested_by_id' => $asker->id, 'reason' => 'incident', 'cameras' => 'Goods in', 'footage_from' => now()->subHours(3), 'footage_to' => now()->subHours(2), 'details' => 'Pallet dropped.', 'status' => 'approved']);

        $this->actingAs(User::factory()->create())->get(route('cctv.index'))->assertForbidden();
        $this->actingAs($other)->get(route('cctv.show', $cctv))->assertNotFound();
        $this->get(route('cctv.index'))->assertOk()->assertDontSee('Goods in');
        $this->post(route('cctv.release', $cctv), ['released_to' => 'Me', 'release_method' => 'viewed'])->assertForbidden();
        $this->actingAs($asker)->get(route('cctv.index'))->assertOk()->assertSee('Goods in');

        $this->actingAs($manager)->post(route('cctv.release', $cctv), ['released_to' => 'Warehouse manager', 'release_method' => 'viewed'])
            ->assertSessionHas('status', 'Recorded. No copy was made, so the request is closed.');
        $this->assertSame(['closed', null], [$cctv->fresh()->status, $cctv->fresh()->keep_until]);
    }
}
