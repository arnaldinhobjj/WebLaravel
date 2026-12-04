<?php

namespace Tests\Feature;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TicketBulkUpdateTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    protected function setUp(): void
    {
        parent::setUp();

        $this->me = User::factory()->withPermissions('tickets.view_all', 'tickets.edit', 'tickets.assign')->create(['name' => 'Alex Morgan']);
        $this->actingAs($this->me);
    }

    public function test_several_tickets_change_at_once_and_each_change_is_logged(): void
    {
        $sam = User::factory()->create(['name' => 'Sam Okafor']);
        $first = Ticket::factory()->create(['priority' => 'normal']);
        $second = Ticket::factory()->create(['priority' => 'low', 'assignee_id' => $this->me->id]);
        $untouched = Ticket::factory()->create(['priority' => 'normal']);

        $this->from('/ticket')
            ->patch(route('tickets.bulk'), ['tickets' => [$first->id, $second->id], 'status' => 'in_progress', 'priority' => 'high', 'assignee' => (string) $sam->id])
            ->assertRedirect('/ticket')
            ->assertSessionHas('status', '2 tickets updated.');

        foreach ([$first->fresh(), $second->fresh()] as $ticket) {
            $this->assertSame(TicketStatus::InProgress, $ticket->status);
            $this->assertSame(TicketPriority::High, $ticket->priority);
            $this->assertSame($sam->id, $ticket->assignee_id);
            $this->assertSame(['status', 'priority', 'assignee'], $ticket->activities()->pluck('type')->all());
        }
        $this->assertSame(TicketStatus::Open, $untouched->fresh()->status);

        $this->patch(route('tickets.bulk'), ['tickets' => [$first->id], 'assignee' => 'none'])->assertSessionHas('status', '1 ticket updated.');
        $this->assertNull($first->fresh()->assignee_id);
    }

    public function test_tickets_you_may_not_see_are_left_alone(): void
    {
        $person = User::factory()->withPermissions('tickets.edit')->create();
        $theirs = Ticket::factory()->create(['requester_id' => $person->id]);
        $someoneElses = Ticket::factory()->create();

        $this->actingAs($person)
            ->patch(route('tickets.bulk'), ['tickets' => [$theirs->id, $someoneElses->id], 'status' => 'closed'])
            ->assertSessionHas('status', '1 ticket updated.');

        $this->assertSame(TicketStatus::Closed, $theirs->fresh()->status);
        $this->assertSame(TicketStatus::Open, $someoneElses->fresh()->status);
    }

    public function test_each_kind_of_change_needs_its_permission(): void
    {
        $requester = User::factory()->create();
        $ticket = Ticket::factory()->create(['requester_id' => $requester->id]);

        $this->actingAs($requester)->patch(route('tickets.bulk'), ['tickets' => [$ticket->id], 'status' => 'closed'])->assertForbidden();
        $this->actingAs($requester)->patch(route('tickets.bulk'), ['tickets' => [$ticket->id], 'assignee' => (string) $requester->id])->assertForbidden();

        $this->assertSame(TicketStatus::Open, $ticket->fresh()->status);
        $this->assertNull($ticket->fresh()->assignee_id);
        $this->actingAs($requester)->get('/ticket')->assertDontSee('Apply to selected');
    }

    public function test_it_needs_tickets_and_something_to_change(): void
    {
        $ticket = Ticket::factory()->create();

        $this->patch(route('tickets.bulk'), ['status' => 'closed'])->assertSessionHasErrors(['tickets' => 'Select at least one ticket.']);
        $this->patch(route('tickets.bulk'), ['tickets' => [$ticket->id]])->assertSessionHasErrors('bulk');
        $this->patch(route('tickets.bulk'), ['tickets' => [$ticket->id], 'assignee' => '999999'])->assertSessionHasErrors('assignee');
        $this->patch(route('tickets.bulk'), ['tickets' => range(1, 101), 'status' => 'closed'])->assertSessionHasErrors('tickets');

        $this->assertSame(TicketStatus::Open, $ticket->fresh()->status);
    }

    public function test_the_list_offers_the_changes_you_may_make(): void
    {
        $ticket = Ticket::factory()->create();

        $this->get('/ticket')
            ->assertSee('Apply to selected')
            ->assertSee('name="tickets[]" value="'.$ticket->id.'"', false)
            ->assertSee('<option value="none">Unassigned</option>', false);

        $editorOnly = User::factory()->withPermissions('tickets.view_all', 'tickets.edit')->create();
        $this->actingAs($editorOnly)->get('/ticket')
            ->assertSee('Apply to selected')
            ->assertDontSee('<option value="none">Unassigned</option>', false);
    }
}
