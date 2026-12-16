<?php

namespace Tests\Feature;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use App\Support\TicketTargets;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class TicketTargetsTest extends TestCase
{
    use RefreshDatabase;

    private User $agent;

    private User $requester;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->withoutDefer();
        config(['fortvale.actions.path' => storage_path('framework/testing/no-shared-actions')]);
        $this->travelTo('2026-12-10 10:00:00');
        $this->agent = User::factory()->withPermissions('tickets.view_all', 'tickets.edit')->create(['name' => 'Alex Morgan']);
        $this->requester = User::factory()->create();
    }

    private function ticket(TicketPriority $priority, ?User $assignee = null): Ticket
    {
        return Ticket::open(['subject' => 'Printer jammed', 'description' => 'Floor 2', 'priority' => $priority->value, 'category' => 'it', 'assignee_id' => $assignee?->id], $this->requester);
    }

    public function test_tickets_get_targets_for_their_priority_and_show_where_they_stand(): void
    {
        $ticket = $this->ticket(TicketPriority::High, $this->agent);

        $this->assertEquals(now()->addHours(4), $ticket->respond_by);
        $this->assertEquals(now()->addHours(24), $ticket->resolve_by);
        $this->assertSame('on_track', TicketTargets::respondState($ticket));

        $this->travel(3)->hours();
        $this->assertSame('due_soon', TicketTargets::respondState($ticket->fresh()));
        $ticket->fresh()->addComment('On it.', $this->agent);
        $this->assertSame('met', TicketTargets::respondState($ticket->fresh()));

        $this->travel(22)->hours();
        $this->assertSame('overdue', TicketTargets::resolveState($ticket->fresh()));
        $this->actingAs($this->agent)->get(route('tickets.show', $ticket))->assertSee('Resolve target')->assertSee('Overdue');
        $this->get(route('tickets.index', ['targets' => 'overdue']))->assertSee('Printer jammed')->assertSee('Target missed');

        $ticket->fresh()->applyChanges(['status' => TicketStatus::Resolved->value], $this->agent);
        $this->assertSame('missed', TicketTargets::resolveState($ticket->fresh()));
        $this->get(route('tickets.index', ['targets' => 'overdue']))->assertDontSee('Printer jammed');
    }

    public function test_changing_priority_resets_the_targets_from_when_the_ticket_was_opened(): void
    {
        $ticket = $this->ticket(TicketPriority::Low);
        $this->travel(2)->hours();

        $ticket->applyChanges(['priority' => TicketPriority::Urgent->value], $this->agent);

        $this->assertEquals($ticket->created_at->copy()->addHour(), $ticket->fresh()->respond_by);
        $this->assertSame('overdue', TicketTargets::respondState($ticket->fresh()));
    }

    public function test_the_assignee_is_warned_before_and_when_a_target_is_missed(): void
    {
        $ticket = $this->ticket(TicketPriority::Urgent, $this->agent);
        $unassigned = $this->ticket(TicketPriority::Urgent);

        $this->artisan('reminders:send --ticket-targets')->assertSuccessful();
        $this->assertSame(0, $this->agent->notifications()->count());

        $this->travel(50)->minutes();
        $this->artisan('reminders:send --ticket-targets')->assertSuccessful();
        $this->artisan('reminders:send --ticket-targets')->assertSuccessful();
        $titles = $this->agent->notifications()->pluck('data')->pluck('title')->sort()->values()->all();
        $this->assertSame(collect(["Ticket #{$ticket->id} first reply due by 11:00: Printer jammed", "Ticket #{$unassigned->id} first reply due by 11:00: Printer jammed"])->sort()->values()->all(), $titles);

        $this->travel(15)->minutes();
        $ticket->fresh()->addComment('On it.', $this->agent);
        $this->artisan('reminders:send --ticket-targets')->assertSuccessful();
        $this->assertSame(1, $this->agent->notifications()->where('data', 'like', '%missed its first reply target%')->count());
        $this->assertSame(0, $this->requester->notifications()->count());
    }

    public function test_only_people_allowed_can_change_the_targets(): void
    {
        $this->actingAs($this->agent)->get(route('tickets.targets.edit'))->assertOk()->assertSee('Response targets and assignment');
        $this->put(route('tickets.targets.update'), ['targets' => ['urgent' => ['respond' => 2, 'resolve' => 8]]])->assertForbidden();

        $admin = User::factory()->withPermissions('tickets.view', 'tickets.targets')->create();
        $this->actingAs($admin)->put(route('tickets.targets.update'), ['targets' => [
            'urgent' => ['respond' => 2, 'resolve' => 8], 'high' => ['respond' => 4, 'resolve' => 24],
            'normal' => ['respond' => 8, 'resolve' => 72], 'low' => ['respond' => '', 'resolve' => ''],
        ]])->assertSessionHasNoErrors();
        $this->assertSame(['respond' => 2, 'resolve' => 8], TicketTargets::all()['urgent']);
        $this->assertSame(['respond' => null, 'resolve' => null], TicketTargets::all()['low']);
        $this->assertNull($this->ticket(TicketPriority::Low)->respond_by);

        $this->put(route('tickets.targets.update'), ['targets' => ['urgent' => ['respond' => 8, 'resolve' => 2]]])->assertSessionHasErrors('targets.urgent.resolve');
    }
}
