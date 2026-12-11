<?php

namespace Tests\Feature;

use App\Models\ChangeRequest;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChangeRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_change_is_approved_by_someone_else_warned_about_clashes_and_closed_with_how_it_went(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $engineer = User::factory()->withPermissions('changes.view', 'changes.create', 'changes.manage')->create(['name' => 'Sam Okafor']);
        $lead = User::factory()->withPermissions('changes.view', 'changes.manage')->create(['name' => 'Priya Natarajan']);
        $change = ['system' => 'Firewall', 'description' => 'Apply firmware 7.4.2.', 'reason' => 'Security fix.', 'impact' => 'Internet down for 10 minutes.', 'rollback_plan' => 'Boot the previous image.'];

        $this->actingAs($engineer)->post(route('changes.store'), [...$change, 'title' => 'Firewall firmware', 'kind' => 'standard', 'risk' => 'high', 'starts_at' => '2026-12-12T07:00', 'ends_at' => '2026-12-12T08:00'])
            ->assertSessionHasErrors(['risk' => 'A standard change has to be low risk; make it a normal change instead.']);
        $this->post(route('changes.store'), [...$change, 'title' => 'Firewall firmware', 'kind' => 'normal', 'risk' => 'medium', 'rollback_plan' => '', 'starts_at' => '2026-12-09T07:00', 'ends_at' => '2026-12-09T06:00'])
            ->assertSessionHasErrors(['rollback_plan' => 'Say how you’d undo it if it goes wrong.', 'starts_at' => 'Pick a time that hasn’t passed. For something already done, log an emergency change.', 'ends_at' => 'It has to end after it starts.']);

        $response = $this->post(route('changes.store'), [...$change, 'title' => 'Rotate the Wi-Fi password', 'system' => 'Wi-Fi', 'kind' => 'standard', 'risk' => 'low', 'rollback_plan' => '', 'starts_at' => '2026-12-12T07:30', 'ends_at' => '2026-12-12T07:45']);
        $wifi = ChangeRequest::latest('id')->first();
        $response->assertSessionHas('status', "{$wifi->reference()} is pre-approved as a standard change.");
        $this->assertSame('approved', $wifi->status);
        $this->assertCount(0, $lead->notifications);

        $response = $this->post(route('changes.store'), [...$change, 'title' => 'Firewall firmware', 'kind' => 'normal', 'risk' => 'medium', 'starts_at' => '2026-12-12T07:00', 'ends_at' => '2026-12-12T08:00']);
        $firmware = ChangeRequest::latest('id')->first();
        $response->assertSessionHas('status', "{$firmware->reference()} sent for approval. Another change is planned at the same time.");
        $this->assertSame(["{$firmware->reference()} needs approval — Firewall firmware (Firewall), Sat 12 Dec 2026, 07:00–08:00. Risk: medium."], $lead->fresh()->notifications->map(fn ($bell): string => $bell->data['title'].' — '.$bell->data['detail'])->all());
        $this->assertCount(0, $engineer->fresh()->notifications);

        $this->get(route('changes.show', $firmware))->assertOk()->assertSeeInOrder(['Waiting for approval', 'At the same time:', "{$wifi->reference()}: Rotate the Wi-Fi password"])->assertDontSee('Approve');
        $this->post(route('changes.approve', $firmware))->assertForbidden();

        $this->actingAs($lead)->get(route('changes.index', ['tab' => 'pending']))->assertSeeInOrder(['To approve', '1', "{$firmware->reference()}: Firewall firmware", 'Firewall', 'Sat 12 Dec 2026, 07:00–08:00', 'Medium', 'Sam Okafor', 'Waiting for approval']);
        $this->post(route('changes.reject', $firmware), ['decision_note' => ''])->assertSessionHasErrors(['decision_note' => 'Say why, so they can try again.'], errorBag: 'decide');
        $this->post(route('changes.approve', $firmware), ['decision_note' => 'Do it before the early shift.'])->assertSessionHas('status', "{$firmware->reference()} approved.");
        $this->post(route('changes.reject', $firmware), ['decision_note' => 'No'])->assertStatus(409);
        $this->assertSame("{$firmware->reference()} approved", $engineer->fresh()->notifications->sole()->data['title']);

        $this->actingAs($engineer)->post(route('changes.close', $firmware), ['outcome' => 'done'])
            ->assertSessionHasErrors(['outcome' => 'It hasn’t started yet. Cancel it instead if it isn’t going ahead.'], errorBag: 'close');

        $this->travelTo('2026-12-12 09:00:00');
        $this->get(route('changes.index'))->assertSeeInOrder(['Finished, not closed', '2', "{$firmware->reference()}: Firewall firmware", 'close it']);
        $this->post(route('changes.close', $firmware), ['outcome' => 'rolled_back', 'outcome_note' => ''])
            ->assertSessionHasErrors(['outcome_note' => 'Say what went wrong and what state it was left in.'], errorBag: 'close');
        $this->post(route('changes.close', $firmware), ['outcome' => 'rolled_back', 'outcome_note' => 'VPN didn’t come back; booted the old image.'])->assertSessionHas('status', 'Closed as rolled back.');
        $this->get(route('changes.show', $firmware))->assertSeeInOrder(['Rolled back', 'Approved', 'Priya Natarajan', 'Do it before the early shift.', 'Closed', 'rolled back', 'VPN didn’t come back'])->assertDontSee('At the same time:');
        $this->get(route('changes.index', ['tab' => 'past']))->assertSeeInOrder(['Rolled back this year', '1', $firmware->reference()]);

        // An emergency change can be logged after it started, within a week.
        $response = $this->post(route('changes.store'), [...$change, 'title' => 'Block a phishing domain', 'kind' => 'emergency', 'risk' => 'low', 'starts_at' => '2026-12-11T22:00', 'ends_at' => '2026-12-11T22:10']);
        $phishing = ChangeRequest::latest('id')->first();
        $response->assertSessionHas('status', "{$phishing->reference()} sent for approval.");
        $this->assertSame("Emergency change {$phishing->reference()} needs approval", $lead->fresh()->notifications->first()->data['title']);
        $this->post(route('changes.cancel', $phishing), ['outcome_note' => 'Logged twice'])->assertSessionHas('status', "{$phishing->reference()} cancelled.");
    }

    public function test_change_requests_need_their_permissions(): void
    {
        Tag::everyone()->update(['permissions' => []]);
        $requester = User::factory()->withPermissions('changes.view', 'changes.create')->create();
        $change = ChangeRequest::create(['title' => 'Upgrade email', 'system' => 'Email', 'kind' => 'normal', 'description' => 'X', 'reason' => 'X', 'risk' => 'low', 'impact' => 'X', 'rollback_plan' => 'X', 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHour(), 'requested_by_id' => $requester->id, 'status' => 'pending']);

        $this->actingAs(User::factory()->create())->get(route('changes.index'))->assertForbidden();
        $reader = User::factory()->withPermissions('changes.view')->create();
        $this->actingAs($reader)->get(route('changes.show', $change))->assertOk()->assertSee('Upgrade email')->assertDontSee('Cancel this change');
        $this->post(route('changes.approve', $change))->assertForbidden();
        $this->post(route('changes.cancel', $change))->assertForbidden();
        $this->post(route('changes.store'), ['title' => 'X'])->assertForbidden();

        $this->actingAs($requester)->post(route('changes.approve', $change))->assertForbidden();
        $this->post(route('changes.cancel', $change))->assertSessionHas('status', "{$change->reference()} cancelled.");
    }
}
