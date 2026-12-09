<?php

namespace Tests\Feature;

use App\Models\HandoverNote;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HandoverTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_note_is_read_by_the_next_shift_and_its_follow_up_resolved(): void
    {
        $this->travelTo('2026-12-07 21:50:00');
        $sam = User::factory()->create(['name' => 'Sam Okafor']);
        $tom = User::factory()->create(['name' => 'Tom Achebe']);

        $this->actingAs($sam)->get(route('handover.index'))->assertOk()->assertSee('<option value="late" selected>', false);
        $this->post(route('handover.store'), ['shift' => 'late'])->assertSessionHasErrors(['body' => 'Say how the shift went.']);
        $this->post(route('handover.store'), ['shift' => 'late', 'body' => "Quiet shift.\nLoading bay 2 door sticking.", 'follow_up' => 'Get the bay 2 door looked at'])
            ->assertSessionHas('status', 'Handover note left for the next shift.');
        $note = HandoverNote::sole();

        $this->post(route('handover.acknowledge', $note))->assertStatus(422);

        $this->travelTo('2026-12-07 22:05:00');
        $this->actingAs($tom)->get(route('handover.index'))->assertOk()
            ->assertSeeInOrder(['Open follow-ups', 'Get the bay 2 door looked at', 'Notes', 'Late shift', 'Sam Okafor', 'Mark as read']);
        $this->post(route('handover.acknowledge', $note))->assertSessionHas('status', 'Marked as read.');
        $this->post(route('handover.acknowledge', $note))->assertSessionHas('status', 'Someone has already read it.');
        $this->post(route('handover.resolve', $note))->assertSessionHas('status', 'Follow-up resolved.');

        $this->get(route('handover.index'))->assertDontSee('Open follow-ups')->assertSee('Read by Tom Achebe, 22:05')->assertSee('Resolved');
        $this->assertSame($tom->id, $note->fresh()->resolved_by_id);
    }

    public function test_notes_without_a_follow_up_cannot_be_resolved_and_others_cannot_see_the_page(): void
    {
        $note = HandoverNote::create(['shift' => 'early', 'body' => 'All fine.', 'written_at' => now()]);
        $this->actingAs(User::factory()->create())->post(route('handover.resolve', $note))->assertNotFound();

        Tag::everyone()->update(['permissions' => []]);
        $this->actingAs(User::factory()->create())->get(route('handover.index'))->assertForbidden();
    }
}
