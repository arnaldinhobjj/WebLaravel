<?php

namespace Tests\Feature;

use App\Models\TrainingCourse;
use App\Models\TrainingRecord;
use App\Models\TrainingRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrainingRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_request_is_approved_by_the_manager_then_booked_and_recorded_as_training(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $course = TrainingCourse::create(['name' => 'Forklift (counterbalance)', 'valid_for_months' => 36]);
        $manager = User::factory()->create(['name' => 'Priya Natarajan']);
        $sam = User::factory()->create(['name' => 'Sam Okafor', 'manager_id' => $manager->id]);

        $this->actingAs($sam)->post(route('training-requests.store'), ['reason' => 'Covering goods-in'])
            ->assertSessionHasErrors(['title' => 'Pick a course or say what the training is.'], errorBag: 'request');
        $this->post(route('training-requests.store'), ['training_course_id' => $course->id, 'title' => 'ignored', 'cost' => '650', 'reason' => 'Covering goods-in on lates.'])
            ->assertSessionHas('status', 'Request sent to Priya Natarajan to decide.');
        $request = TrainingRequest::sole();
        $this->assertNull($request->title);
        $this->post(route('training-requests.decide', $request), ['decision' => 'approved'])->assertForbidden();

        $this->actingAs($manager)->get(route('training-requests.index', ['tab' => 'team']))->assertOk()->assertSeeInOrder(['Sam Okafor', 'Forklift (counterbalance)', '£650.00', 'Waiting for a decision']);
        $this->post(route('training-requests.decide', $request), ['decision' => 'declined'])
            ->assertSessionHasErrors(['decision_note' => 'Say why, so they know where they stand.'], errorBag: 'decision');
        $this->post(route('training-requests.decide', $request), ['decision' => 'approved'])->assertSessionHas('status', 'Approved. A training administrator will book it.');
        $this->post(route('training-requests.book', $request), ['booked_on' => '2026-12-14'])->assertForbidden();

        $admin = User::factory()->withPermissions('training_requests.view', 'training_requests.manage')->create();
        $this->actingAs($admin)->post(route('training-requests.book', $request), ['booked_on' => '2026-12-14', 'provider' => 'RTITB Midlands', 'cost' => '620'])
            ->assertSessionHas('status', 'Booked for 14 Dec 2026.');
        $this->post(route('training-requests.complete', $request))->assertSessionHasErrors(['booked_on' => 'It hasn’t happened yet.'], errorBag: 'booking');

        $this->travelTo('2026-12-15 10:00:00');
        $this->post(route('training-requests.complete', $request))->assertSessionHas('status', 'Marked as attended and added to their training record.');
        $record = TrainingRecord::sole();
        $this->assertSame([$sam->id, '2026-12-14', '2029-12-14'], [$record->user_id, $record->completed_on->toDateString(), $record->expires_on->toDateString()]);
        $this->assertSame(['done', $record->id, '620.00'], [$request->fresh()->status, $request->fresh()->training_record_id, $request->fresh()->cost]);
    }

    public function test_other_people_cannot_see_or_decide_a_request(): void
    {
        $sam = User::factory()->create();
        $request = TrainingRequest::create(['user_id' => $sam->id, 'title' => 'First aid at work', 'reason' => 'Short on nights', 'status' => 'pending']);

        $this->actingAs(User::factory()->create())->get(route('training-requests.show', $request))->assertNotFound();
        $this->post(route('training-requests.decide', $request), ['decision' => 'approved'])->assertNotFound();
        $this->post(route('training-requests.cancel', $request))->assertNotFound();
        $this->get(route('training-requests.index', ['tab' => 'all']))->assertOk()->assertDontSee('First aid at work');

        $this->actingAs($sam)->post(route('training-requests.cancel', $request))->assertSessionHas('status', 'Request cancelled.');
        $this->assertSame('cancelled', $request->fresh()->status);
    }

    public function test_a_request_that_changes_while_someone_acts_on_it_is_not_overwritten(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $manager = User::factory()->create();
        $sam = User::factory()->create(['manager_id' => $manager->id]);
        $admin = User::factory()->withPermissions('training_requests.view', 'training_requests.manage')->create();
        $request = TrainingRequest::create(['user_id' => $sam->id, 'title' => 'First aid at work', 'reason' => 'Short on nights', 'status' => 'pending']);

        // Another request changes the row after this one has loaded it.
        $meanwhile = function (array $changes) use ($request): void {
            TrainingRequest::flushEventListeners();
            $done = false;
            TrainingRequest::retrieved(function (TrainingRequest $loaded) use (&$done, $changes, $request): void {
                if (! $done && $loaded->id === $request->id) {
                    $done = true;
                    TrainingRequest::query()->whereKey($request->id)->toBase()->update($changes);
                }
            });
        };

        $meanwhile(['status' => 'cancelled']);
        $this->actingAs($manager)->post(route('training-requests.decide', $request), ['decision' => 'approved'])->assertStatus(409);
        $this->assertSame(['cancelled', null], [$request->fresh()->status, $request->fresh()->decided_by_id]);

        $request->forceFill(['status' => 'approved'])->save();
        $meanwhile(['status' => 'cancelled']);
        $this->actingAs($admin)->post(route('training-requests.book', $request), ['booked_on' => '2026-12-08'])->assertStatus(409);
        $this->assertSame(['cancelled', null], [$request->fresh()->status, $request->fresh()->booked_on]);

        $request->forceFill(['status' => 'booked', 'booked_on' => '2026-12-08'])->save();
        $meanwhile(['status' => 'cancelled']);
        $this->post(route('training-requests.complete', $request))->assertStatus(409);
        $this->assertSame('cancelled', $request->fresh()->status);

        $request->forceFill(['status' => 'booked'])->save();
        $meanwhile(['status' => 'done']);
        $this->actingAs($sam)->post(route('training-requests.cancel', $request))->assertStatus(409);
        $this->assertSame('done', $request->fresh()->status);
        TrainingRequest::flushEventListeners();
    }
}
