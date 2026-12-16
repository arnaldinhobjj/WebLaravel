<?php

namespace Tests\Feature;

use App\Models\Ticket;
use App\Models\User;
use App\Support\TicketAssignment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class TicketAssignmentTest extends TestCase
{
    use RefreshDatabase;

    private User $ana;

    private User $ben;

    private User $requester;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->withoutDefer();
        config(['fortvale.actions.path' => storage_path('framework/testing/no-shared-actions')]);
        $this->ana = User::factory()->withPermissions('tickets.view_all', 'tickets.edit')->create(['name' => 'Ana']);
        $this->ben = User::factory()->withPermissions('tickets.view_all', 'tickets.edit')->create(['name' => 'Ben']);
        $this->requester = User::factory()->create();
    }

    private function open(string $category = 'it', ?User $assignee = null): Ticket
    {
        return Ticket::open(['subject' => 'Help', 'description' => 'Please', 'category' => $category, 'priority' => 'normal', 'assignee_id' => $assignee?->id], $this->requester);
    }

    public function test_tickets_take_turns_and_say_they_were_assigned_automatically(): void
    {
        TicketAssignment::save(['it' => ['mode' => 'turns', 'people' => [$this->ana->id, $this->ben->id]]]);

        $this->assertSame([$this->ana->id, $this->ben->id, $this->ana->id], [$this->open()->assignee_id, $this->open()->assignee_id, $this->open()->assignee_id]);
        $this->assertNull($this->open('general')->assignee_id);
        $this->assertSame($this->ben->id, $this->open('it', $this->ben)->assignee_id);

        $entry = Ticket::first()->activities()->where('type', 'auto_assigned')->sole();
        $this->assertSame('Fort Vale assigned this to Ana by the IT & printers rule', $entry->actorName().' '.$entry->summary());
    }

    public function test_least_busy_and_people_who_cannot_take_tickets_are_skipped(): void
    {
        TicketAssignment::save(['it' => ['mode' => 'least_busy', 'people' => [$this->ana->id, $this->ben->id]]]);
        $this->open('it', $this->ana);

        $this->assertSame($this->ben->id, $this->open()->assignee_id);

        $this->ben->forceFill(['away_from' => today(), 'away_until' => today()->addDay(), 'deputy_id' => $this->ana->id])->save();
        $this->assertSame($this->ana->id, $this->open()->assignee_id);

        $this->ben->deactivate();
        $this->assertSame($this->ana->id, $this->open()->assignee_id);

        $this->ana->tags()->detach();
        $this->assertNull($this->open()->assignee_id);
    }

    public function test_rules_are_set_on_the_targets_page_by_people_allowed(): void
    {
        $this->actingAs($this->ana)->put(route('tickets.targets.assignment'), ['rules' => ['it' => ['mode' => 'person', 'people' => [$this->ben->id]]]])->assertForbidden();

        $admin = User::factory()->withPermissions('tickets.view', 'tickets.targets')->create();
        $this->actingAs($admin)->get(route('tickets.targets.edit'))->assertOk()->assertSee('Who new tickets go to');
        $this->put(route('tickets.targets.assignment'), ['rules' => ['it' => ['mode' => 'person', 'people' => [$this->requester->id]]]])->assertSessionHasErrors('rules.it.people.0', null, 'assignment');
        $this->put(route('tickets.targets.assignment'), ['rules' => ['it' => ['mode' => 'person', 'people' => [$this->ben->id]], 'facilities' => ['mode' => 'turns']]])->assertSessionHasNoErrors();

        $this->assertSame(['mode' => 'person', 'people' => [$this->ben->id]], TicketAssignment::rules()['it']);
        $this->assertSame('off', TicketAssignment::rules()['facilities']['mode']);
        $this->assertSame($this->ben->id, $this->open()->assignee_id);
    }
}
