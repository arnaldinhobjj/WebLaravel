<?php

namespace Tests\Feature;

use App\Models\Complaint;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ComplaintTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_complaint_is_acknowledged_answered_and_reopened_when_the_complainant_is_not_satisfied(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $officer = User::factory()->withPermissions('complaints.view', 'complaints.create', 'complaints.edit')->create();
        $priya = User::factory()->create(['name' => 'Priya Natarajan']);

        $this->actingAs($officer)->post(route('complaints.store'), ['complainant' => '', 'received_on' => '2026-12-10', 'channel' => 'email', 'category' => 'delivery', 'summary' => '', 'details' => ''])
            ->assertSessionHasErrors(['complainant' => 'Say who complained.', 'summary' => 'Give it a short title.', 'details' => 'Say what they’re unhappy about.']);
        $response = $this->post(route('complaints.store'), ['complainant' => 'Harbour Café', 'contact' => 'orders@harbour.example', 'received_on' => '2026-12-10', 'channel' => 'email', 'category' => 'delivery', 'summary' => 'Pallet left in the rain', 'details' => 'Driver left the pallet outside; half the boxes were soaked.', 'owner_id' => $priya->id]);
        $complaint = Complaint::sole();
        $response->assertSessionHas('status', "{$complaint->reference()} logged. Acknowledge it by Mon 14 Dec and answer by Thu 7 Jan.");
        $this->assertSame("Complaint {$complaint->reference()} is yours", $priya->notifications->sole()->data['title']);

        $this->travelTo('2026-12-15 10:00:00');
        $this->get(route('complaints.index'))->assertOk()->assertSeeInOrder(['Overdue', '1', "{$complaint->reference()}: Pallet left in the rain", 'Harbour Café', '7 Jan', 'acknowledge by 14 Dec', 'Priya Natarajan', 'Open']);
        $this->get(route('complaints.index', ['tab' => 'overdue']))->assertSee($complaint->reference());
        $this->post(route('complaints.acknowledge', $complaint), ['acknowledged_on' => '2026-12-09'])
            ->assertSessionHasErrors(['acknowledged_on' => 'That’s before it arrived.'], errorBag: 'acknowledge');
        $this->post(route('complaints.acknowledge', $complaint), ['acknowledged_on' => '2026-12-14'])->assertSessionHas('status', 'Acknowledgement recorded.');
        $this->get(route('complaints.index', ['tab' => 'overdue']))->assertDontSee($complaint->reference());

        $this->post(route('complaints.resolve', $complaint), ['outcome' => 'upheld', 'response' => '', 'remedy' => 'lots'])
            ->assertSessionHasErrors(['response' => 'Say what you told them and what you’re doing about it.', 'remedy' => 'Give an amount in pounds, e.g. 25 or 49.99.'], errorBag: 'resolve');
        $this->post(route('complaints.resolve', $complaint), ['outcome' => 'partly', 'response' => 'Apologised and credited the damaged boxes.', 'remedy' => '84.50'])
            ->assertSessionHas('status', 'Resolved as partly upheld.');
        $this->assertSame(['resolved', 8450, '2026-12-15'], [$complaint->fresh()->status, $complaint->fresh()->remedy_cents, $complaint->fresh()->resolved_on->toDateString()]);
        $this->post(route('complaints.resolve', $complaint), ['outcome' => 'upheld', 'response' => 'Again'])->assertStatus(409);
        $this->get(route('complaints.index'))->assertSeeInOrder(['Upheld this year', '1 of 1']);

        $this->travelTo('2027-01-04 10:00:00');
        $this->post(route('complaints.escalate', $complaint), ['escalation_note' => ''])
            ->assertSessionHasErrors(['escalation_note' => 'Say why they’re not satisfied.'], errorBag: 'escalate');
        $this->post(route('complaints.escalate', $complaint), ['escalation_note' => 'Want the whole delivery credited, not just the wet boxes.'])
            ->assertSessionHas('status', 'Escalated. Answer again by Mon 1 Feb.');
        $this->get(route('complaints.show', $complaint))->assertSeeInOrder(['Escalated', 'answer by Mon 1 Feb', 'Want the whole delivery credited', 'Earlier answer', 'Partly upheld', 'Apologised and credited', '£84.50']);
        $this->post(route('complaints.escalate', $complaint), ['escalation_note' => 'Again'])->assertStatus(409);
    }

    public function test_answering_keeps_an_acknowledgement_recorded_meanwhile(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $officer = User::factory()->withPermissions('complaints.view', 'complaints.edit')->create();
        $complaint = Complaint::create(['complainant' => 'Harbour Café', 'received_on' => '2026-12-07', 'channel' => 'email', 'category' => 'delivery', 'summary' => 'Late pallet', 'details' => 'Two days late.', 'status' => 'open']);
        // A colleague records that it was acknowledged on Tuesday just after this request loads it.
        $acknowledged = false;
        Complaint::retrieved(function (Complaint $loaded) use (&$acknowledged): void {
            if (! $acknowledged) {
                $acknowledged = true;
                Complaint::whereKey($loaded->id)->toBase()->update(['acknowledged_on' => '2026-12-08']);
            }
        });

        $this->actingAs($officer)->post(route('complaints.resolve', $complaint), ['outcome' => 'upheld', 'response' => 'Apologised.'])->assertSessionHas('status');
        $this->assertTrue($acknowledged);
        $this->assertSame(['resolved', '2026-12-08'], [$complaint->fresh()->status, $complaint->fresh()->acknowledged_on->toDateString()]);
    }

    public function test_complaints_need_their_permissions(): void
    {
        Tag::everyone()->update(['permissions' => []]);
        $complaint = Complaint::create(['complainant' => 'A', 'received_on' => today(), 'channel' => 'phone', 'category' => 'staff', 'summary' => 'Rude driver', 'details' => 'X', 'status' => 'open']);

        $this->actingAs(User::factory()->create())->get(route('complaints.index'))->assertForbidden();
        $this->actingAs(User::factory()->withPermissions('complaints.view', 'complaints.create')->create())->get(route('complaints.show', $complaint))->assertOk()->assertSee('Rude driver')->assertDontSee('Answer and resolve');
        $this->post(route('complaints.resolve', $complaint), ['outcome' => 'upheld', 'response' => 'Sorry'])->assertForbidden();
    }
}
