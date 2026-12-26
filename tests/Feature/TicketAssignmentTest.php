<?php

namespace Tests\Feature;

use App\Models\Ticket;
use App\Models\TicketRequestType;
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

    private function open(string $category = 'it', ?User $assignee = null, string $subject = 'Help', ?TicketRequestType $form = null): Ticket
    {
        return Ticket::open(['subject' => $subject, 'description' => 'Please', 'category' => $category, 'priority' => 'normal', 'assignee_id' => $assignee?->id, 'request_type_id' => $form?->id], $this->requester);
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
        $this->actingAs($this->ana)->put(route('tickets.targets.assignment'), ['complete' => 1, 'rules' => ['it' => ['mode' => 'person', 'people' => [$this->ben->id]]]])->assertForbidden();

        $admin = User::factory()->withPermissions('tickets.view', 'tickets.targets')->create();
        $this->actingAs($admin)->get(route('tickets.targets.edit'))->assertOk()->assertSee('Who new tickets go to');
        $this->put(route('tickets.targets.assignment'), ['complete' => 1, 'rules' => ['it' => ['mode' => 'person', 'people' => [$this->requester->id]]]])->assertSessionHasErrors('rules.it.people.0', null, 'assignment');
        $this->put(route('tickets.targets.assignment'), ['complete' => 1, 'rules' => ['it' => ['mode' => 'person', 'people' => [$this->ben->id]], 'facilities' => ['mode' => 'turns']]])->assertSessionHasNoErrors();

        $this->assertSame(['mode' => 'person', 'people' => [$this->ben->id]], TicketAssignment::rules()['it']);
        $this->assertSame('off', TicketAssignment::rules()['facilities']['mode']);
        $this->assertSame($this->ben->id, $this->open()->assignee_id);
    }

    public function test_form_and_subject_word_rules_come_before_the_category_rule(): void
    {
        $laptopForm = TicketRequestType::factory()->create();
        $otherForm = TicketRequestType::factory()->create(['name' => 'Desk move']);
        TicketAssignment::save(['it' => ['mode' => 'person', 'people' => [$this->ben->id]]]);
        TicketAssignment::saveFormRules([$laptopForm->id => ['mode' => 'person', 'people' => [$this->ben->id]]]);
        TicketAssignment::saveKeywordRules([['keyword' => 'VPN', 'mode' => 'person', 'people' => [$this->ana->id]]]);

        $vpn = $this->open(subject: 'My vpn keeps dropping');
        $this->assertSame($this->ana->id, $vpn->assignee_id);
        $entry = $vpn->activities()->where('type', 'auto_assigned')->sole();
        $this->assertSame('Fort Vale assigned this to Ana by the ‘VPN’ keyword rule', $entry->actorName().' '.$entry->summary());

        $laptop = $this->open(subject: 'VPN for the new starter', form: $laptopForm);
        $this->assertSame($this->ben->id, $laptop->assignee_id);
        $entry = $laptop->activities()->where('type', 'auto_assigned')->sole();
        $this->assertSame('Fort Vale assigned this to Ben by the ‘New starter laptop’ form rule', $entry->actorName().' '.$entry->summary());
        $this->assertSame($this->ana->id, $this->open(subject: 'VPN for the desk move', form: $otherForm)->assignee_id);
        $this->assertSame($this->ben->id, $this->open(subject: 'Printer jam')->assignee_id);
        $this->assertNull($this->open('general', subject: 'Printer jam')->assignee_id);

        // Nobody free on the form's rule: the next matching rule decides.
        $this->ben->forceFill(['away_from' => today(), 'away_until' => today()->addDay(), 'deputy_id' => $this->ana->id])->save();
        $this->assertSame($this->ana->id, $this->open(subject: 'VPN on my new laptop', form: $laptopForm)->assignee_id);
        $this->assertNull($this->open(subject: 'New laptop', form: $laptopForm)->assignee_id);
    }

    public function test_subject_words_match_whole_words_only(): void
    {
        TicketAssignment::saveKeywordRules([
            ['keyword' => 'IT', 'mode' => 'person', 'people' => [$this->ana->id]],
            ['keyword' => 'C++', 'mode' => 'person', 'people' => [$this->ben->id]],
            ['keyword' => 'café door', 'mode' => 'person', 'people' => [$this->ben->id]],
        ]);

        foreach (['Kitchen tap', 'Site gate', 'ITÉ badge', 'Room IT2', 'Café doors'] as $subject) {
            $this->assertNull($this->open(subject: $subject)->assignee_id, $subject);
        }
        foreach (['IT', 'Ask it about a mouse', 'New mouse (IT)', 'IT: new mouse', 'IT/phones'] as $subject) {
            $this->assertSame($this->ana->id, $this->open(subject: $subject)->assignee_id, $subject);
        }
        $this->assertSame($this->ben->id, $this->open(subject: 'Install C++ tools')->assignee_id);
        $this->assertSame($this->ben->id, $this->open(subject: 'CAFÉ DOOR sticks')->assignee_id);
    }

    public function test_the_person_who_opened_the_ticket_is_skipped(): void
    {
        $this->requester = $this->ana;
        TicketAssignment::save(['it' => ['mode' => 'person', 'people' => [$this->ana->id, $this->ben->id]]]);
        $this->assertSame($this->ben->id, $this->open()->assignee_id);

        // Nobody else on the subject word's rule: the category's rule decides.
        TicketAssignment::saveKeywordRules([['keyword' => 'VPN', 'mode' => 'person', 'people' => [$this->ana->id]]]);
        $this->assertSame($this->ben->id, $this->open(subject: 'VPN down')->assignee_id);

        TicketAssignment::save(['it' => ['mode' => 'person', 'people' => [$this->ana->id]]]);
        $ticket = $this->open(subject: 'VPN down');
        $this->assertNull($ticket->assignee_id);
        $this->assertFalse($ticket->activities()->where('type', 'auto_assigned')->exists());
    }

    public function test_turns_carry_on_after_someone_who_is_skipped(): void
    {
        $cat = User::factory()->withPermissions('tickets.view_all', 'tickets.edit')->create(['name' => 'Cat']);
        TicketAssignment::save(['it' => ['mode' => 'turns', 'people' => [$this->ana->id, $this->ben->id, $cat->id]]]);
        $this->open();
        $this->assertSame($this->ben->id, $this->open()->assignee_id);

        // Ben had the last turn and opens the next ticket: it goes to Cat, not back to Ana.
        $this->requester = $this->ben;
        $this->assertSame($cat->id, $this->open()->assignee_id);
        $this->assertSame($this->ana->id, $this->open()->assignee_id);
    }

    public function test_form_and_subject_word_rules_are_set_on_the_targets_page(): void
    {
        $form = TicketRequestType::factory()->create();
        $admin = User::factory()->withPermissions('tickets.view', 'tickets.targets')->create();
        $this->actingAs($admin)->get(route('tickets.targets.edit'))->assertOk()
            ->assertSeeInOrder(['By request form', 'New starter laptop', 'By words in the subject', 'By category']);

        $this->put(route('tickets.targets.assignment'), ['complete' => 1, 'keywords' => [['keyword' => 'VPN', 'mode' => 'person', 'people' => [$this->requester->id]]]])
            ->assertSessionHasErrors('keywords.0.people.0', null, 'assignment');

        $this->put(route('tickets.targets.assignment'), [
            'complete' => 1,
            'rules' => ['it' => ['mode' => 'person', 'people' => [$this->ana->id]]],
            'forms' => [$form->id => ['mode' => 'turns', 'people' => [$this->ana->id, $this->ben->id]], 999 => ['mode' => 'person', 'people' => [$this->ben->id]]],
            'keywords' => [
                ['keyword' => ' printer ', 'mode' => 'least_busy', 'people' => [$this->ben->id]],
                ['keyword' => '', 'mode' => 'person', 'people' => [$this->ana->id]],
                ['keyword' => 'Printer', 'mode' => 'person', 'people' => [$this->ana->id]],
                ['keyword' => 'VPN', 'mode' => 'person', 'people' => []],
            ],
        ])->assertSessionHasNoErrors();

        $this->assertSame([$form->id => ['mode' => 'turns', 'people' => [$this->ana->id, $this->ben->id]]], TicketAssignment::formRules());
        $this->assertSame([
            ['keyword' => 'printer', 'mode' => 'least_busy', 'people' => [$this->ben->id]],
            ['keyword' => 'VPN', 'mode' => 'off', 'people' => []],
        ], TicketAssignment::keywordRules());
        $this->assertSame(['mode' => 'person', 'people' => [$this->ana->id]], TicketAssignment::rules()['it']);

        $this->get(route('tickets.targets.edit'))->assertSee('value="printer"', false);
    }

    public function test_too_many_subject_words_save_nothing(): void
    {
        $admin = User::factory()->withPermissions('tickets.view', 'tickets.targets')->create();
        $keywords = array_map(fn (int $number): array => ['keyword' => "word {$number}", 'mode' => 'person', 'people' => [$this->ana->id]], range(1, TicketAssignment::MAX_KEYWORDS + 1));

        $this->actingAs($admin)->put(route('tickets.targets.assignment'), [
            'complete' => 1,
            'rules' => ['it' => ['mode' => 'person', 'people' => [$this->ben->id]]],
            'keywords' => $keywords,
        ])->assertSessionHasErrors('keywords', null, 'assignment');

        $this->assertSame('off', TicketAssignment::rules()['it']['mode']);
        $this->assertSame([], TicketAssignment::keywordRules());
    }

    public function test_a_form_that_arrives_cut_short_saves_nothing(): void
    {
        $admin = User::factory()->withPermissions('tickets.view', 'tickets.targets')->create();
        $rules = ['it' => ['mode' => 'person', 'people' => [$this->ana->id]]];
        TicketAssignment::save($rules);

        // PHP drops everything past max_input_vars, so the end of the form is missing.
        $this->actingAs($admin)->put(route('tickets.targets.assignment'), [
            'keywords' => [['keyword' => 'VPN', 'mode' => 'person', 'people' => [$this->ben->id]]],
        ])->assertSessionHasErrors('complete', null, 'assignment');

        $this->assertSame($rules['it'], TicketAssignment::rules()['it']);
        $this->assertSame([], TicketAssignment::keywordRules());
        $this->get(route('tickets.targets.edit'))->assertSee('name="complete"', false);
    }
}
