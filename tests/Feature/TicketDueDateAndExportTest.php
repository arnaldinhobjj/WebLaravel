<?php

namespace Tests\Feature;

use App\Ai\Skills\SkillRegistry;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TicketDueDateAndExportTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-01 10:00:00');
        $this->me = User::factory()->withPermissions('tickets.view_all', 'tickets.edit', 'tickets.assign')->create(['name' => 'Alex Morgan']);
        $this->actingAs($this->me);
    }

    public function test_a_due_date_can_be_set_on_a_new_ticket_but_not_in_the_past(): void
    {
        $this->post('/ticket', ['subject' => 'Old date', 'description' => 'x', 'category' => 'it', 'priority' => 'normal', 'due_on' => '2026-11-30'])
            ->assertSessionHasErrors('due_on');

        $this->post('/ticket', ['subject' => 'Badge reader', 'description' => 'x', 'category' => 'it', 'priority' => 'normal', 'due_on' => '2026-12-04']);

        $ticket = Ticket::sole();
        $this->assertSame('2026-12-04', $ticket->due_on->toDateString());
        $this->get(route('tickets.show', $ticket))->assertSee('Due 4 Dec');
    }

    public function test_changing_and_removing_the_due_date_is_logged(): void
    {
        $ticket = Ticket::factory()->create();

        $this->patch(route('tickets.update', $ticket), ['due_on' => '2026-12-10'])->assertSessionHas('status', 'Ticket updated.');
        $this->patch(route('tickets.update', $ticket), ['due_on' => '2026-12-12']);
        $this->patch(route('tickets.update', $ticket), ['due_on' => '2026-12-12'])->assertSessionHas('status', 'Nothing changed.');
        $this->patch(route('tickets.update', $ticket), ['due_on' => null]);

        $this->assertNull($ticket->fresh()->due_on);
        $this->get(route('tickets.show', $ticket))
            ->assertSee('set the due date to 10 Dec 2026')
            ->assertSee('moved the due date from 10 Dec 2026 to 12 Dec 2026')
            ->assertSee('removed the due date (12 Dec 2026)');
    }

    public function test_changing_the_due_date_needs_the_edit_permission(): void
    {
        $requester = User::factory()->create();
        $ticket = Ticket::factory()->create(['requester_id' => $requester->id]);

        $this->actingAs($requester)->patch(route('tickets.update', $ticket), ['due_on' => '2026-12-10'])->assertForbidden();

        $this->assertNull($ticket->fresh()->due_on);
    }

    public function test_the_list_filters_and_sorts_by_due_date(): void
    {
        Ticket::factory()->create(['subject' => 'Late one', 'due_on' => '2026-11-28']);
        Ticket::factory()->create(['subject' => 'Late but resolved', 'due_on' => '2026-11-28', 'status' => 'resolved']);
        Ticket::factory()->create(['subject' => 'For today', 'due_on' => '2026-12-01']);
        Ticket::factory()->create(['subject' => 'Next week', 'due_on' => '2026-12-06']);
        Ticket::factory()->create(['subject' => 'Whenever']);

        $this->get('/ticket?due=overdue&status=all')
            ->assertSee('Late one')->assertSee('Overdue · 28 Nov')
            ->assertDontSee('Late but resolved')->assertDontSee('For today');
        $this->get('/ticket?due=today')->assertSee('For today')->assertSee('Due today')->assertDontSee('Late one');
        $this->get('/ticket?due=week')->assertSee('For today')->assertSee('Next week')->assertDontSee('Late one');
        $this->get('/ticket?due=none')->assertSee('Whenever')->assertDontSee('Next week');

        $this->get('/ticket?sort=due')->assertSeeInOrder(['Late one', 'For today', 'Next week', 'Whenever']);
    }

    public function test_the_export_has_the_tickets_of_the_list_with_its_filters(): void
    {
        $sam = User::factory()->create(['name' => 'Sam Okafor']);
        Ticket::factory()->create(['subject' => 'Printer jam', 'priority' => 'high', 'assignee_id' => $sam->id, 'due_on' => '2026-12-03']);
        Ticket::factory()->create(['subject' => 'Low thing', 'priority' => 'low']);
        Ticket::factory()->create(['subject' => 'Closed thing', 'priority' => 'high', 'status' => 'closed']);

        $response = $this->get('/ticket/export?priority=high')->assertOk()->assertDownload('tickets-2026-12-01.csv');
        $csv = $response->streamedContent();

        $this->assertStringStartsWith('Ticket,Subject,Status,Priority,Category,Requester,Assignee,Due,', $csv);
        $this->assertStringContainsString('"Printer jam",Open,High', $csv);
        $this->assertStringContainsString('"Sam Okafor",2026-12-03', $csv);
        $this->assertStringNotContainsString('Low thing', $csv);
        $this->assertStringNotContainsString('Closed thing', $csv); // the Active tab is the default, as on the page
    }

    public function test_the_export_only_has_tickets_you_may_see_and_keeps_formulas_as_text(): void
    {
        $person = User::factory()->create();
        Ticket::factory()->create(['subject' => '=HYPERLINK("http://example.test","x")', 'requester_id' => $person->id]);
        Ticket::factory()->create(['subject' => 'Someone else’s ticket']);

        $csv = $this->actingAs($person)->get('/ticket/export')->assertOk()->streamedContent();

        $this->assertStringContainsString('"\'=HYPERLINK(""http://example.test"",""x"")"', $csv);
        $this->assertStringNotContainsString('Someone else', $csv);
    }

    public function test_the_ai_can_set_and_remove_a_due_date(): void
    {
        $ticket = Ticket::factory()->create();
        $skills = app(SkillRegistry::class);

        $result = $skills->run($this->me, 'tickets.update', ['ticket' => $ticket->id, 'due' => '2026-12-05'])->toArray();
        $this->assertSame('2026-12-05', $result['data']['due']);

        $this->assertFalse($skills->run($this->me, 'tickets.update', ['ticket' => $ticket->id, 'due' => '5 December'])->toArray()['ok']);

        $skills->run($this->me, 'tickets.update', ['ticket' => $ticket->id, 'due' => 'none']);
        $this->assertNull($ticket->fresh()->due_on);
    }
}
