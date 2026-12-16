<?php

namespace Tests\Feature;

use App\Ai\Skills\Abilities\TicketsActivity;
use App\Enums\TicketStatus;
use App\Mail\FortValeEmail;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\TicketLink;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class TicketHelpdeskTest extends TestCase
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

        $this->agent = User::factory()->withPermissions('tickets.view_all', 'tickets.edit', 'tickets.assign')->create(['name' => 'Alex Morgan', 'username' => 'alex', 'email' => 'alex@fortvale.test']);
        $this->requester = User::factory()->create(['name' => 'Rita Requester', 'username' => 'rita', 'email' => 'rita@fortvale.test']);
    }

    // Internal notes

    public function test_internal_notes_are_seen_and_emailed_only_to_people_who_edit_tickets(): void
    {
        $sam = User::factory()->withPermissions('tickets.view_all', 'tickets.edit')->create(['username' => 'sam', 'email' => 'sam@fortvale.test']);
        $pat = User::factory()->withPermissions('tickets.view_all')->create(['username' => 'pat', 'email' => 'pat@fortvale.test']);
        $ticket = Ticket::factory()->create(['requester_id' => $this->requester->id, 'assignee_id' => $pat->id]);
        $ticket->followers()->create(['user_id' => $pat->id]);

        $this->actingAs($this->agent)
            ->post(route('tickets.comment', $ticket), ['body' => 'Vendor says it is the PSU. @sam @pat', 'internal' => '1'])
            ->assertRedirect()
            ->assertSessionHas('status', 'Internal note added.');

        $note = $ticket->activities()->where('type', 'note')->sole();
        $this->assertSame('note', $note->type);
        $this->assertTrue($ticket->isFollowedBy($sam));
        $this->assertNull($ticket->fresh()->first_replied_at);
        Mail::assertSent(FortValeEmail::class, fn (FortValeEmail $mail) => $mail->hasTo('sam@fortvale.test'));
        Mail::assertNotSent(FortValeEmail::class, fn (FortValeEmail $mail) => $mail->hasTo('pat@fortvale.test') || $mail->hasTo('rita@fortvale.test'));

        $this->get(route('tickets.show', $ticket))->assertSee('Internal note')->assertSee('Vendor says it is the PSU.');
        $this->actingAs($pat)->get(route('tickets.show', $ticket))->assertOk()->assertDontSee('Vendor says it is the PSU.');
        $this->actingAs($this->requester)->get(route('tickets.show', $ticket))->assertOk()->assertDontSee('Vendor says it is the PSU.');
        $this->actingAs($this->requester)->get(route('activity.index'))->assertDontSee('added an internal note');
        $this->actingAs($this->agent)->get(route('activity.index'))->assertSee('added an internal note');
    }

    public function test_only_people_who_edit_tickets_post_internal_notes_and_notes_have_no_files(): void
    {
        $ticket = Ticket::factory()->create(['requester_id' => $this->requester->id]);

        $this->actingAs($this->requester)
            ->post(route('tickets.comment', $ticket), ['body' => 'Sneaky', 'internal' => '1'])
            ->assertForbidden();

        $this->actingAs($this->agent)
            ->post(route('tickets.comment', $ticket), ['body' => 'With a file', 'internal' => '1', 'files' => [UploadedFile::fake()->create('log.txt', 1)]])
            ->assertSessionHasErrors('files');

        $this->assertSame(0, $ticket->activities()->whereIn('type', ['note', 'comment'])->count());
    }

    // Requester replies, first reply and the "No reply yet" filter

    public function test_a_requester_reply_reopens_a_resolved_or_waiting_ticket_but_not_a_closed_one(): void
    {
        $resolved = Ticket::factory()->create(['requester_id' => $this->requester->id, 'status' => TicketStatus::Resolved, 'resolved_at' => now()->subDay()]);
        $waiting = Ticket::factory()->create(['requester_id' => $this->requester->id, 'status' => TicketStatus::Waiting, 'waiting_until' => '2026-12-20']);
        $closed = Ticket::factory()->create(['requester_id' => $this->requester->id, 'status' => TicketStatus::Closed, 'resolved_at' => now()->subDay()]);

        $this->actingAs($this->requester);
        foreach ([$resolved, $waiting, $closed] as $ticket) {
            $this->post(route('tickets.comment', $ticket), ['body' => 'Still broken.'])->assertRedirect();
        }

        $this->assertSame(TicketStatus::Open, $resolved->fresh()->status);
        $this->assertNull($resolved->fresh()->resolved_at);
        $this->assertSame(TicketStatus::Open, $waiting->fresh()->status);
        $this->assertNull($waiting->fresh()->waiting_until);
        $this->assertSame(TicketStatus::Closed, $closed->fresh()->status);

        // Someone else replying leaves the status alone.
        $other = Ticket::factory()->create(['requester_id' => $this->requester->id, 'status' => TicketStatus::Resolved, 'resolved_at' => now()]);
        $this->actingAs($this->agent)->post(route('tickets.comment', $other), ['body' => 'Glad it works.']);
        $this->assertSame(TicketStatus::Resolved, $other->fresh()->status);
    }

    public function test_the_first_reply_by_someone_other_than_the_requester_is_recorded_and_filterable(): void
    {
        $answered = Ticket::factory()->create(['requester_id' => $this->requester->id, 'subject' => 'Answered one']);
        $waitingForUs = Ticket::factory()->create(['requester_id' => $this->requester->id, 'subject' => 'Nobody answered']);

        $this->actingAs($this->requester)->post(route('tickets.comment', $waitingForUs), ['body' => 'Any news?']);
        $this->assertNull($waitingForUs->fresh()->first_replied_at);

        $this->travel(90)->minutes();
        $this->actingAs($this->agent)->post(route('tickets.comment', $answered), ['body' => 'Looking now.']);
        $firstReply = $answered->fresh()->first_replied_at;
        $this->assertNotNull($firstReply);

        $this->travel(10)->minutes();
        $this->post(route('tickets.comment', $answered), ['body' => 'Fixed.']);
        $this->assertTrue($firstReply->equalTo($answered->fresh()->first_replied_at));

        $this->get(route('tickets.show', $answered))->assertSee('1 hour 30 minutes after opening');
        $this->get(route('tickets.index', ['replied' => 'none']))->assertSee('Nobody answered')->assertDontSee('Answered one');

        $csv = $this->get(route('tickets.export', ['status' => 'all']))->streamedContent();
        $this->assertStringContainsString('First reply', $csv);
        $this->assertStringContainsString($firstReply->format('Y-m-d H:i'), $csv);
    }

    // Waiting until a date, and the daily housekeeping

    public function test_waiting_until_needs_the_waiting_status_and_is_cleared_when_the_ticket_moves_on(): void
    {
        $ticket = Ticket::factory()->create(['requester_id' => $this->requester->id]);
        $this->actingAs($this->agent);

        $this->patch(route('tickets.update', $ticket), ['status' => 'open', 'waiting_until' => '2026-12-14'])->assertSessionHasErrors('waiting_until');
        $this->patch(route('tickets.update', $ticket), ['status' => 'waiting', 'waiting_until' => '2026-12-10'])->assertSessionHasErrors('waiting_until');

        $this->patch(route('tickets.update', $ticket), ['status' => 'waiting', 'waiting_until' => '2026-12-14'])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-14', $ticket->fresh()->waiting_until->toDateString());
        $this->get(route('tickets.show', $ticket))->assertSee('set it to wait until 14 Dec 2026');

        $this->patch(route('tickets.update', $ticket), ['status' => 'in_progress'])->assertSessionHasNoErrors();
        $this->assertNull($ticket->fresh()->waiting_until);
    }

    public function test_the_details_form_still_saves_when_it_sends_the_waiting_date_back_unchanged(): void
    {
        $ticket = Ticket::factory()->create(['status' => TicketStatus::Waiting, 'waiting_until' => '2026-12-14', 'priority' => 'normal']);
        $this->actingAs($this->agent);

        $this->patch(route('tickets.update', $ticket), ['status' => 'resolved', 'priority' => 'normal', 'waiting_until' => '2026-12-14'])->assertSessionHasNoErrors();
        $this->assertSame(TicketStatus::Resolved, $ticket->fresh()->status);
        $this->assertNull($ticket->fresh()->waiting_until);

        // A date that has come but not been picked up by housekeeping yet doesn't block other changes.
        $due = Ticket::factory()->create(['status' => TicketStatus::Waiting, 'waiting_until' => '2026-12-10', 'priority' => 'normal']);
        $this->patch(route('tickets.update', $due), ['status' => 'waiting', 'priority' => 'high', 'waiting_until' => '2026-12-10'])->assertSessionHasNoErrors();
        $this->assertSame('high', $due->fresh()->priority->value);
    }

    public function test_a_requester_reply_does_not_reopen_a_ticket_closed_meanwhile(): void
    {
        $ticket = Ticket::factory()->create(['requester_id' => $this->requester->id, 'status' => TicketStatus::Resolved, 'resolved_at' => now()->subDay()]);
        $this->meanwhileOnceLoaded(Ticket::class, fn () => Ticket::whereKey($ticket->id)->update(['status' => TicketStatus::Closed->value]));

        $this->actingAs($this->requester)->post(route('tickets.comment', $ticket), ['body' => 'One more thing.'])->assertRedirect();

        $this->assertSame(TicketStatus::Closed, $ticket->fresh()->status);
    }

    public function test_a_requester_reply_on_a_ticket_resolved_meanwhile_clears_its_resolved_time(): void
    {
        $ticket = Ticket::factory()->create(['requester_id' => $this->requester->id]);
        $this->meanwhileOnceLoaded(Ticket::class, fn () => Ticket::whereKey($ticket->id)->update(['status' => TicketStatus::Resolved->value, 'resolved_at' => now()->subDays(10)]));

        $this->actingAs($this->requester)->post(route('tickets.comment', $ticket), ['body' => 'Not fixed.'])->assertRedirect();

        $this->assertSame(TicketStatus::Open, $ticket->fresh()->status);
        $this->assertNull($ticket->fresh()->resolved_at);
    }

    public function test_setting_a_closed_ticket_back_to_resolved_restarts_the_auto_close_wait(): void
    {
        $ticket = Ticket::factory()->create(['status' => TicketStatus::Closed, 'resolved_at' => now()->subDays(30)]);

        $this->actingAs($this->agent)->patch(route('tickets.update', $ticket), ['status' => 'resolved'])->assertSessionHasNoErrors();
        $this->artisan('tickets:housekeeping');

        $this->assertSame(TicketStatus::Resolved, $ticket->fresh()->status);
        $this->assertTrue($ticket->fresh()->resolved_at->isSameDay(now()));
    }

    public function test_housekeeping_reopens_waiting_tickets_whose_day_has_come_and_tells_the_assignee(): void
    {
        $due = Ticket::factory()->create(['subject' => 'Printer part', 'status' => TicketStatus::Waiting, 'waiting_until' => '2026-12-10', 'assignee_id' => $this->agent->id]);
        $later = Ticket::factory()->create(['status' => TicketStatus::Waiting, 'waiting_until' => '2026-12-11']);
        $noDate = Ticket::factory()->create(['status' => TicketStatus::Waiting]);

        $this->artisan('tickets:housekeeping')->expectsOutput('Reopened 1 waiting ticket, closed 0 resolved tickets.')->assertSuccessful();

        $this->assertSame(TicketStatus::Open, $due->fresh()->status);
        $this->assertNull($due->fresh()->waiting_until);
        $this->assertSame(TicketStatus::Waiting, $later->fresh()->status);
        $this->assertSame(TicketStatus::Waiting, $noDate->fresh()->status);
        $this->assertSame("Ticket #{$due->id} is open again: Printer part", $this->agent->notifications->sole()->data['title']);

        $this->actingAs($this->agent)->get(route('tickets.show', $due))->assertSee('Fort Vale')->assertSee('reopened this, as the date it was waiting for has come');
    }

    public function test_housekeeping_closes_tickets_left_resolved_for_the_configured_days(): void
    {
        $old = Ticket::factory()->create(['status' => TicketStatus::Resolved, 'resolved_at' => now()->subDays(7)->subMinute()]);
        $recent = Ticket::factory()->create(['status' => TicketStatus::Resolved, 'resolved_at' => now()->subDays(6)]);
        $open = Ticket::factory()->create();

        $this->artisan('tickets:housekeeping')->expectsOutput('Reopened 0 waiting tickets, closed 1 resolved ticket.');

        $this->assertSame(TicketStatus::Closed, $old->fresh()->status);
        $this->assertSame('auto_closed', $old->activities()->reorder()->latest('id')->first()->type);
        $this->assertSame(TicketStatus::Resolved, $recent->fresh()->status);
        $this->assertSame(TicketStatus::Open, $open->fresh()->status);
        Mail::assertNothingSent();

        config(['fortvale.tickets.auto_close_days' => 0]);
        $this->travel(30)->days();
        $this->artisan('tickets:housekeeping')->expectsOutput('Reopened 0 waiting tickets, closed 0 resolved tickets.');
        $this->assertSame(TicketStatus::Resolved, $recent->fresh()->status);
    }

    // Ratings

    public function test_the_requester_rates_a_resolved_ticket_and_people_who_edit_tickets_see_it(): void
    {
        $active = Ticket::factory()->create(['requester_id' => $this->requester->id]);
        $ticket = Ticket::factory()->create(['requester_id' => $this->requester->id, 'status' => TicketStatus::Resolved, 'resolved_at' => now()]);

        $this->actingAs($this->requester)->post(route('tickets.rate', $active), ['satisfaction' => 'good'])->assertForbidden();
        $this->actingAs($this->agent)->post(route('tickets.rate', $ticket), ['satisfaction' => 'good'])->assertForbidden();

        $this->actingAs($this->requester)->get(route('tickets.show', $ticket))->assertSee('How was the help?');
        $this->post(route('tickets.rate', $ticket), ['satisfaction' => 'meh'])->assertSessionHasErrors('satisfaction');
        $this->post(route('tickets.rate', $ticket), ['satisfaction' => 'poor', 'satisfaction_note' => 'Took three days'])->assertSessionHasNoErrors();
        $this->post(route('tickets.rate', $ticket), ['satisfaction' => 'good', 'satisfaction_note' => 'Sorted in the end'])->assertSessionHasNoErrors();

        $ticket->refresh();
        $this->assertSame('good', $ticket->satisfaction);
        $this->assertSame('Sorted in the end', $ticket->satisfaction_note);
        $this->assertSame(2, $ticket->activities()->where('type', 'rated')->count());

        $this->actingAs($this->agent)->get(route('tickets.show', $ticket))->assertSee('Rita Requester rated it')->assertSee('Sorted in the end');
        $csv = $this->get(route('tickets.export', ['status' => 'all']))->streamedContent();
        $this->assertStringContainsString('Rating,"Rating comment"', $csv);
        $this->assertStringContainsString('Good,"Sorted in the end"', $csv);
    }

    // Related tickets

    public function test_related_tickets_are_linked_both_ways_and_can_be_unlinked(): void
    {
        $ticket = Ticket::factory()->create(['subject' => 'Printer jams']);
        $other = Ticket::factory()->create(['subject' => 'Toner order']);
        $hidden = Ticket::factory()->create();
        $this->actingAs($this->agent);

        $this->post(route('tickets.links.store', $ticket), ['related' => '#'.$ticket->id])->assertSessionHasErrors(['related' => 'A ticket can’t be related to itself.']);
        $this->post(route('tickets.links.store', $ticket), ['related' => '999999'])->assertSessionHasErrors('related');

        $this->post(route('tickets.links.store', $ticket), ['related' => '#'.$other->id])->assertSessionHasNoErrors();
        $this->post(route('tickets.links.store', $other), ['related' => (string) $ticket->id])->assertSessionHasErrors(['related' => "This ticket is already linked to #{$ticket->id}."]);
        $this->assertSame(1, TicketLink::count());

        $this->get(route('tickets.show', $ticket))->assertSee('Toner order')->assertSee('linked this to #'.$other->id);
        $this->get(route('tickets.show', $other))->assertSee('Printer jams');

        // People who may not see a ticket can't link to it, nor see it listed.
        $requesterTicket = Ticket::factory()->create(['requester_id' => $this->requester->id]);
        TicketLink::create(['ticket_id' => min($requesterTicket->id, $hidden->id), 'related_id' => max($requesterTicket->id, $hidden->id)]);
        $this->actingAs($this->requester)->get(route('tickets.show', $requesterTicket))->assertDontSee('#'.$hidden->id.'</strong>', false);
        $this->post(route('tickets.links.store', $requesterTicket), ['related' => (string) $hidden->id])->assertForbidden();

        $this->actingAs($this->agent)->delete(route('tickets.links.destroy', [$other, $ticket]))->assertSessionHas('status', "Removed the link to #{$ticket->id}.");
        $this->assertFalse($ticket->isRelatedTo($other));
        $this->assertSame(1, $ticket->activities()->where('type', 'unlinked')->count());
    }

    public function test_links_are_capped_on_both_tickets_and_hidden_tickets_cannot_be_unlinked(): void
    {
        $full = Ticket::factory()->create();
        foreach (Ticket::factory()->count(20)->create() as $other) {
            TicketLink::create(['ticket_id' => min($full->id, $other->id), 'related_id' => max($full->id, $other->id)]);
        }
        $fresh = Ticket::factory()->create();

        $this->actingAs($this->agent)->post(route('tickets.links.store', $fresh), ['related' => (string) $full->id])->assertSessionHasErrors('related');
        $this->assertSame(20, TicketLink::count());

        $limitedEditor = User::factory()->withPermissions('tickets.edit')->create();
        $mine = Ticket::factory()->create(['requester_id' => $limitedEditor->id]);
        $hidden = Ticket::factory()->create();
        TicketLink::create(['ticket_id' => min($mine->id, $hidden->id), 'related_id' => max($mine->id, $hidden->id)]);

        $this->actingAs($limitedEditor)->delete(route('tickets.links.destroy', [$mine, $hidden]))->assertNotFound();
        $this->assertTrue($mine->isRelatedTo($hidden));
        $this->assertSame(0, $hidden->activities()->count());
    }

    // Editing replies

    public function test_authors_can_change_their_reply_for_fifteen_minutes(): void
    {
        $ticket = Ticket::factory()->create(['requester_id' => $this->requester->id]);
        $this->actingAs($this->agent)->post(route('tickets.comment', $ticket), ['body' => 'Restart teh printer.']);
        $reply = $ticket->comments()->sole();

        $this->actingAs($this->requester)->patch(route('tickets.comment.update', [$ticket, $reply]), ['body' => 'Hacked'])->assertForbidden();
        $this->actingAs($this->agent)->get(route('tickets.show', $ticket))->assertSee('class="edit-reply"', false);

        $this->travel(10)->minutes();
        $this->patch(route('tickets.comment.update', [$ticket, $reply]), ['body' => 'Restart the printer.'])->assertRedirect();
        $this->assertSame('Restart the printer.', $reply->fresh()->body);
        $this->assertNotNull($reply->fresh()->edited_at);
        $this->get(route('tickets.show', $ticket))->assertSee('(edited)');

        $this->travel(6)->minutes();
        $this->patch(route('tickets.comment.update', [$ticket, $reply]), ['body' => 'Too late'])->assertForbidden();
        $this->assertSame('Restart the printer.', $reply->fresh()->body);

        $elsewhere = Ticket::factory()->create();
        $this->patch(route('tickets.comment.update', [$elsewhere, $reply]), ['body' => 'Wrong ticket'])->assertNotFound();
    }

    // Assigning and opening similar tickets

    public function test_the_assignee_picker_shows_how_many_active_tickets_each_person_has(): void
    {
        $busy = User::factory()->create(['name' => 'Busy Bee']);
        Ticket::factory()->count(2)->create(['assignee_id' => $busy->id]);
        Ticket::factory()->create(['assignee_id' => $busy->id, 'status' => TicketStatus::Closed]);
        $ticket = Ticket::factory()->create();

        $this->actingAs($this->agent)->get(route('tickets.show', $ticket))->assertSee('Busy Bee (2 active)');
        $this->get(route('tickets.create'))->assertSee('Busy Bee (2 active)');
    }

    public function test_open_a_similar_ticket_prefills_the_new_ticket_form(): void
    {
        $ticket = Ticket::factory()->create(['subject' => 'Badge reader dead', 'category' => 'facilities', 'priority' => 'high']);

        $this->actingAs($this->agent)->get(route('tickets.show', $ticket))
            ->assertSee(e(route('tickets.create', ['subject' => 'Badge reader dead', 'category' => 'facilities', 'priority' => 'high'])), false);
        $this->get(route('tickets.create', ['subject' => 'Badge reader dead', 'category' => 'facilities']))->assertSee('value="Badge reader dead"', false);
    }

    // Overdue reminders

    public function test_assignees_are_told_once_when_their_ticket_goes_overdue(): void
    {
        Tag::everyone()->update(['permissions' => []]);
        $assignee = User::factory()->withPermissions('tickets.view')->create();
        $cannotSee = User::factory()->create();
        $late = Ticket::factory()->create(['subject' => 'Fix VPN', 'priority' => 'high', 'status' => TicketStatus::InProgress, 'assignee_id' => $assignee->id, 'due_on' => '2026-12-09']);
        Ticket::factory()->create(['assignee_id' => $assignee->id, 'due_on' => '2026-12-10']);
        Ticket::factory()->create(['assignee_id' => $assignee->id, 'due_on' => '2026-12-09', 'status' => TicketStatus::Resolved]);
        Ticket::factory()->create(['assignee_id' => $cannotSee->id, 'due_on' => '2026-12-09']);
        Ticket::factory()->create(['due_on' => '2026-12-09']);

        $this->artisan('reminders:send')->assertSuccessful();
        $this->artisan('reminders:send');

        $reminder = $assignee->notifications->sole();
        $this->assertSame("Ticket #{$late->id} overdue since 9 Dec: Fix VPN", $reminder->data['title']);
        $this->assertSame('High priority, in progress · resolve it or set a new due date.', $reminder->data['detail']);
        $this->assertSame('/ticket/'.$late->id, $reminder->data['url']);
        $this->assertCount(0, $cannotSee->notifications);
    }

    public function test_internal_notes_stay_out_of_the_ai_ticket_activity(): void
    {
        $ticket = Ticket::factory()->create();
        $note = $ticket->addNote('Secret vendor price', $this->agent);
        $ticket->addComment('Public answer', $this->agent);

        $events = collect(app(TicketsActivity::class)->run($this->agent, ['ticket' => $ticket->id])->data['events']);

        $this->assertTrue($events->contains(fn (array $event): bool => str_contains($event['what'], 'Public answer')));
        $this->assertFalse($events->contains(fn (array $event): bool => str_contains($event['what'], 'Secret vendor price')));
        $this->assertSame('note', $note->fresh()->type);
    }
}
