<?php

namespace Tests\Feature;

use App\Enums\TicketStatus;
use App\Models\SavedReply;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SavedRepliesAndDuplicatesTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    protected function setUp(): void
    {
        parent::setUp();

        $this->me = User::factory()->withPermissions('tickets.view_all', 'tickets.edit')->create(['name' => 'Alex Morgan']);
        $this->actingAs($this->me);
    }

    // Saved replies

    public function test_saved_replies_can_be_added_changed_and_deleted(): void
    {
        $this->post(route('tickets.replies.store'), ['name' => 'Part ordered', 'body' => 'Hi {requester}, the part is on its way.'])
            ->assertRedirect(route('tickets.replies.index'));

        $reply = SavedReply::sole();
        $this->assertSame($this->me->id, $reply->user_id);
        $this->get(route('tickets.replies.index'))->assertSee('Part ordered');

        $this->put(route('tickets.replies.update', $reply), ['name' => 'Part shipped', 'body' => 'Shipped.']);
        $this->assertSame('Part shipped', $reply->fresh()->name);

        $this->delete(route('tickets.replies.destroy', $reply));
        $this->assertModelMissing($reply);

        $this->post(route('tickets.replies.store'), ['name' => '', 'body' => ''])->assertSessionHasErrors(['name', 'body']);
    }

    public function test_saved_replies_are_personal(): void
    {
        $theirs = SavedReply::factory()->create(['name' => 'Their reply']);

        $this->get(route('tickets.replies.index'))->assertDontSee('Their reply');
        $this->put(route('tickets.replies.update', $theirs), ['name' => 'Mine now', 'body' => 'x'])->assertNotFound();
        $this->delete(route('tickets.replies.destroy', $theirs))->assertNotFound();
        $this->assertSame('Their reply', $theirs->fresh()->name);
    }

    public function test_there_is_a_limit_on_saved_replies(): void
    {
        SavedReply::factory()->count(SavedReply::MAX_PER_PERSON)->create(['user_id' => $this->me->id]);

        $this->post(route('tickets.replies.store'), ['name' => 'One more', 'body' => 'x'])->assertSessionHasErrors('name');
        $this->assertSame(SavedReply::MAX_PER_PERSON, SavedReply::count());
    }

    public function test_the_reply_box_offers_saved_replies_filled_in_for_the_ticket(): void
    {
        $priya = User::factory()->create(['name' => 'Priya Natarajan']);
        $ticket = Ticket::factory()->create(['requester_id' => $priya->id, 'subject' => 'Badge reader']);
        SavedReply::factory()->create(['user_id' => $this->me->id, 'name' => 'Looking', 'body' => 'Hi {requester}, {me} is on {ticket} ({subject}).']);

        $this->get(route('tickets.show', $ticket))
            ->assertSee('Insert saved reply')
            ->assertSee('data-body="Hi Priya Natarajan, Alex Morgan is on #'.$ticket->id.' (Badge reader)."', false);
    }

    // Duplicates

    public function test_a_ticket_can_be_closed_as_a_duplicate_and_reopened(): void
    {
        $original = Ticket::factory()->create(['subject' => 'Printer 2 offline']);
        $copy = Ticket::factory()->create();

        $this->post(route('tickets.duplicate', $copy), ['original' => '#'.$original->id])->assertSessionHasNoErrors();

        $copy->refresh();
        $this->assertSame($original->id, $copy->duplicate_of_id);
        $this->assertSame(TicketStatus::Closed, $copy->status);
        $this->get(route('tickets.show', $copy))
            ->assertSee('Closed as a duplicate of')
            ->assertSee('Printer 2 offline')
            ->assertSee("closed this as a duplicate of #{$original->id}");
        $this->get(route('tickets.show', $original))
            ->assertSee("closed #{$copy->id} as a duplicate of this ticket")
            ->assertSee('Duplicates');

        $this->delete(route('tickets.duplicate.destroy', $copy));
        $copy->refresh();
        $this->assertNull($copy->duplicate_of_id);
        $this->assertSame(TicketStatus::Open, $copy->status);
        $this->get(route('tickets.show', $copy))->assertSee("marked this as not a duplicate of #{$original->id}");
    }

    public function test_merging_keeps_what_the_duplicate_said_and_tells_its_requester_when_resolved(): void
    {
        $requester = User::factory()->create(['name' => 'Rita Requester']);
        $original = Ticket::factory()->create(['subject' => 'Printer 2 offline']);
        $copy = Ticket::factory()->create(['requester_id' => $requester->id, 'subject' => 'Cannot print', 'description' => 'Tray 3 jammed too.']);

        $copy->markAsDuplicateOf($original, $this->me);

        $note = $original->activities()->where('type', 'note')->sole();
        $this->assertSame("Merged from #{$copy->id} (Rita Requester): Cannot print\n\nTray 3 jammed too.", $note->body);
        $this->assertFalse($note->isVisibleTo($requester));

        $original->fresh()->applyChanges(['status' => TicketStatus::Resolved->value], $this->me);

        $this->assertStringStartsWith("#{$original->id}, the ticket this one was merged into, is now resolved.", $copy->comments()->sole()->body);
        $this->assertSame(TicketStatus::Closed, $copy->fresh()->status);
    }

    public function test_reopening_a_duplicate_removes_the_link(): void
    {
        $original = Ticket::factory()->create();
        $copy = Ticket::factory()->create();
        $copy->markAsDuplicateOf($original, $this->me);

        $this->patch(route('tickets.update', $copy), ['status' => 'open']);

        $this->assertNull($copy->fresh()->duplicate_of_id);
        $this->get(route('tickets.show', $copy))->assertDontSee('Closed as a duplicate of')->assertSee("marked this as not a duplicate of #{$original->id}");
    }

    public function test_duplicates_must_point_at_another_ticket_you_can_see(): void
    {
        $person = User::factory()->withPermissions('tickets.edit')->create();
        $theirs = Ticket::factory()->create(['requester_id' => $person->id]);
        $hidden = Ticket::factory()->create();

        $this->actingAs($person)->post(route('tickets.duplicate', $theirs), ['original' => (string) $hidden->id])->assertSessionHasErrors('original');
        $this->actingAs($person)->post(route('tickets.duplicate', $theirs), ['original' => (string) $theirs->id])->assertSessionHasErrors('original');
        $this->actingAs($person)->post(route('tickets.duplicate', $theirs), ['original' => 'abc'])->assertSessionHasErrors('original');

        $this->assertNull($theirs->fresh()->duplicate_of_id);
    }

    public function test_duplicates_do_not_chain(): void
    {
        $original = Ticket::factory()->create();
        $first = Ticket::factory()->create();
        $second = Ticket::factory()->create();
        $first->markAsDuplicateOf($original, $this->me);

        $this->post(route('tickets.duplicate', $second), ['original' => (string) $first->id])
            ->assertSessionHasErrors(['original' => "#{$first->id} is itself a duplicate of #{$original->id}. Use #{$original->id} instead."]);
        $this->post(route('tickets.duplicate', $original), ['original' => (string) $second->id])->assertSessionHasErrors('original');
    }

    public function test_closing_as_a_duplicate_needs_the_edit_permission(): void
    {
        $requester = User::factory()->create();
        $ticket = Ticket::factory()->create(['requester_id' => $requester->id]);
        $other = Ticket::factory()->create(['requester_id' => $requester->id]);

        $this->actingAs($requester)->post(route('tickets.duplicate', $ticket), ['original' => (string) $other->id])->assertForbidden();
        $this->assertNull($ticket->fresh()->duplicate_of_id);
    }
}
