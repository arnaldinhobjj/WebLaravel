<?php

namespace Tests\Feature;

use App\Models\DataRequest;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DataRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_request_is_due_a_month_after_proof_of_identity_and_can_be_extended_once(): void
    {
        $this->travelTo('2026-01-31 10:00:00');
        $officer = User::factory()->withPermissions('data_requests.view', 'data_requests.create', 'data_requests.edit')->create();
        $helena = User::factory()->create(['name' => 'Helena Brandt']);

        $this->actingAs($officer)->post(route('data-requests.store'), ['kind' => 'access', 'requester_name' => '', 'received_on' => '2026-01-31', 'details' => ''])
            ->assertSessionHasErrors(['requester_name' => 'Say who made the request.', 'details' => 'Say what they asked for.']);
        $response = $this->post(route('data-requests.store'), ['kind' => 'access', 'requester_name' => 'Jordan Ellis', 'requester_contact' => 'jordan@example.com', 'received_on' => '2026-01-31', 'details' => 'A copy of all CCTV and emails about me.', 'assigned_to_id' => $helena->id]);
        $request = DataRequest::sole();
        $response->assertSessionHas('status', "{$request->reference()} logged. It’s due by 28 Feb 2026.");
        $this->assertCount(1, $helena->notifications);

        $this->post(route('data-requests.identity', $request), ['step' => 'requested', 'on' => '2026-01-31'])->assertSessionHas('status', 'Noted. The clock stops until their ID arrives.');
        $this->assertNull($request->fresh()->dueOn());
        $this->get(route('data-requests.index'))->assertOk()->assertSeeInOrder([$request->reference(), 'Jordan Ellis', 'clock stopped', 'Helena Brandt', 'Waiting for ID']);

        $this->travelTo('2026-02-10 10:00:00');
        $this->post(route('data-requests.identity', $request), ['step' => 'verified', 'on' => '2026-02-09'])->assertSessionHas('status', 'ID checked. It’s now due by 9 Mar 2026.');

        $this->post(route('data-requests.extend', $request), ['extension_reason' => ''])
            ->assertSessionHasErrors(['extension_reason' => 'Say why it needs longer; you have to tell them.'], errorBag: 'extend');
        $this->post(route('data-requests.extend', $request), ['extension_reason' => 'Footage from three sites to redact.'])
            ->assertSessionHas('status', 'Extended. It’s now due by 9 May 2026. Tell them why within the first month.');
        $this->post(route('data-requests.extend', $request), ['extension_reason' => 'Again'])->assertStatus(409);

        $this->travelTo('2026-05-11 10:00:00');
        $this->get(route('data-requests.index', ['tab' => 'overdue']))->assertSee($request->reference());

        $this->post(route('data-requests.close', $request), ['status' => 'done'])
            ->assertSessionHasErrors(['outcome' => 'Say what was sent or done, or why it was refused.'], errorBag: 'close');
        $this->post(route('data-requests.close', $request), ['status' => 'done', 'outcome' => 'Sent redacted footage and 42 emails.'])->assertSessionHas('status', 'Closed as answered.');
        $this->assertSame(['done', '2026-05-11'], [$request->fresh()->status, $request->fresh()->closed_on->toDateString()]);
        $this->post(route('data-requests.assign', $request), ['assigned_to_id' => $officer->id])->assertStatus(409);
        $this->get(route('data-requests.index', ['tab' => 'closed']))->assertSeeInOrder([$request->reference(), '11 May 2026', 'Answered']);
    }

    public function test_a_request_waiting_for_proof_of_id_is_not_extended(): void
    {
        $this->travelTo('2026-02-02 10:00:00');
        $officer = User::factory()->withPermissions('data_requests.view', 'data_requests.edit')->create();
        $request = DataRequest::create(['kind' => 'access', 'requester_name' => 'Jordan Ellis', 'received_on' => '2026-01-31', 'details' => 'Emails about me.', 'status' => 'open']);
        // A colleague asks them for ID just after this request loads it, which stops the clock.
        $asked = false;
        DataRequest::retrieved(function (DataRequest $loaded) use (&$asked): void {
            if (! $asked) {
                $asked = true;
                DataRequest::whereKey($loaded->id)->toBase()->update(['identity_requested_on' => '2026-02-02']);
            }
        });

        $this->actingAs($officer)->post(route('data-requests.extend', $request), ['extension_reason' => 'Lots of email to search.'])->assertStatus(409);
        $this->assertTrue($asked);
        $this->assertNull($request->fresh()->extended_on);
    }

    public function test_only_people_who_handle_data_requests_see_them(): void
    {
        Tag::everyone()->update(['permissions' => []]);
        $request = DataRequest::create(['kind' => 'erasure', 'requester_name' => 'Jordan Ellis', 'received_on' => today(), 'details' => 'Erase me', 'status' => 'open']);
        $viewer = User::factory()->withPermissions('data_requests.view')->create();

        $this->actingAs(User::factory()->create())->get(route('data-requests.index'))->assertForbidden();
        $this->get(route('data-requests.show', $request))->assertForbidden();
        $this->actingAs($viewer)->get(route('data-requests.show', $request))->assertOk()->assertSee('Erase their data')->assertDontSee('Close it');
        $this->post(route('data-requests.close', $request), ['status' => 'withdrawn'])->assertForbidden();
        $this->post(route('data-requests.store'), ['kind' => 'access', 'requester_name' => 'X', 'received_on' => today()->toDateString(), 'details' => 'Y'])->assertForbidden();
    }
}
