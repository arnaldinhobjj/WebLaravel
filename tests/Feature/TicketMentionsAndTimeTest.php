<?php

namespace Tests\Feature;

use App\Mail\FortValeEmail;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\TicketTimeEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TicketMentionsAndTimeTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->withoutDefer();
        config(['fortvale.actions.path' => storage_path('framework/testing/no-shared-actions')]);

        $this->me = User::factory()->withPermissions('tickets.view_all', 'tickets.edit')->create(['name' => 'Alex Morgan', 'username' => 'alex.morgan', 'email' => 'alex@fortvale.test']);
        $this->actingAs($this->me);
    }

    // @mentions

    public function test_mentioned_people_follow_the_ticket_and_get_the_mention_email_instead_of_the_reply_email(): void
    {
        $sam = User::factory()->withPermissions('tickets.view_all')->create(['name' => 'Sam Okafor', 'username' => 'sam.okafor', 'email' => 'sam@fortvale.test']);
        $requester = User::factory()->create(['email' => 'requester@fortvale.test']);
        $ticket = Ticket::factory()->create(['requester_id' => $requester->id, 'assignee_id' => $sam->id]);

        $this->post(route('tickets.comment', $ticket), ['body' => '@Sam.Okafor can you check the switch? Mail me at alex@sam.okafor.test']);

        $this->assertTrue($ticket->isFollowedBy($sam));
        Mail::assertSent(FortValeEmail::class, fn (FortValeEmail $mail) => $mail->hasTo('sam@fortvale.test') && str_starts_with($mail->emailSubject, 'Alex Morgan mentioned you on #'.$ticket->id));
        Mail::assertSent(FortValeEmail::class, fn (FortValeEmail $mail) => $mail->hasTo('requester@fortvale.test') && str_starts_with($mail->emailSubject, 'New reply on'));
        $this->assertSame(1, Mail::sent(FortValeEmail::class, fn (FortValeEmail $mail) => $mail->hasTo('sam@fortvale.test'))->count());

        $this->get(route('tickets.show', $ticket))->assertSee('<span class="user-mention" title="Sam Okafor">@Sam.Okafor</span>', false);
    }

    public function test_people_who_cannot_see_the_ticket_are_not_brought_in_by_a_mention(): void
    {
        $outsider = User::factory()->create(['username' => 'outsider', 'email' => 'outsider@fortvale.test']);
        $ticket = Ticket::factory()->create();

        $this->post(route('tickets.comment', $ticket), ['body' => 'Hey @outsider, look at this.']);

        $this->assertFalse($ticket->isFollowedBy($outsider));
        Mail::assertNotSent(FortValeEmail::class, fn (FortValeEmail $mail) => $mail->hasTo('outsider@fortvale.test'));
    }

    public function test_mention_emails_can_be_turned_off_and_you_cannot_mention_yourself(): void
    {
        $sam = User::factory()->withPermissions('tickets.view_all')->create(['username' => 'sam', 'email' => 'sam@fortvale.test', 'email_preferences' => ['mentioned' => false]]);
        $ticket = Ticket::factory()->create();

        $this->post(route('tickets.comment', $ticket), ['body' => '@sam and @alex.morgan']);

        $this->assertTrue($ticket->isFollowedBy($sam));
        $this->assertFalse($ticket->isFollowedBy($this->me));
        Mail::assertNotSent(FortValeEmail::class, fn (FortValeEmail $mail) => $mail->hasTo('sam@fortvale.test') || $mail->hasTo('alex@fortvale.test'));
    }

    public function test_mentions_are_escaped_with_the_rest_of_the_reply(): void
    {
        User::factory()->create(['username' => 'sam', 'name' => 'Sam "<b>" Okafor']);
        $reply = new TicketActivity(['type' => 'comment', 'body' => "<script>x</script>\n@sam"]);

        $this->assertSame('&lt;script&gt;x&lt;/script&gt;<br />'."\n".'<span class="user-mention" title="Sam &quot;&lt;b&gt;&quot; Okafor">@sam</span>', $reply->bodyHtml(['sam' => 'Sam "<b>" Okafor']));
    }

    // Time spent

    public function test_time_can_be_logged_and_your_own_entries_removed(): void
    {
        $ticket = Ticket::factory()->create();

        $this->post(route('tickets.time.store', $ticket), ['time' => '1h 30m', 'note' => 'Replaced the switch'])
            ->assertRedirect(route('tickets.show', $ticket).'#time');
        $this->post(route('tickets.time.store', $ticket), ['time' => '15']);

        $this->assertSame(105, (int) $ticket->timeEntries()->sum('minutes'));
        $this->get(route('tickets.show', $ticket))->assertSee('1 h 45 min')->assertSee('Replaced the switch');

        $someoneElses = TicketTimeEntry::factory()->create(['ticket_id' => $ticket->id]);
        $this->delete(route('tickets.time.destroy', [$ticket, $someoneElses]))->assertNotFound();

        $mine = $ticket->timeEntries()->where('user_id', $this->me->id)->where('minutes', 15)->sole();
        $this->delete(route('tickets.time.destroy', [$ticket, $mine]));
        $this->assertModelMissing($mine);
        $this->assertModelExists($someoneElses);
    }

    public function test_logging_time_needs_the_edit_permission_and_a_readable_time(): void
    {
        $requester = User::factory()->create();
        $ticket = Ticket::factory()->create(['requester_id' => $requester->id]);

        $this->post(route('tickets.time.store', $ticket), ['time' => 'a while'])->assertSessionHasErrors('time');
        $this->actingAs($requester)->post(route('tickets.time.store', $ticket), ['time' => '30m'])->assertForbidden();
        $this->actingAs($requester)->get(route('tickets.show', $ticket))->assertDontSee('Time spent');

        $this->assertSame(0, TicketTimeEntry::count());
    }

    public function test_the_export_has_time_spent_only_for_people_who_work_on_tickets(): void
    {
        $requester = User::factory()->create();
        $ticket = Ticket::factory()->create(['requester_id' => $requester->id]);
        TicketTimeEntry::factory()->create(['ticket_id' => $ticket->id, 'minutes' => 40]);
        TicketTimeEntry::factory()->create(['ticket_id' => $ticket->id, 'minutes' => 20]);

        $this->assertStringContainsString(',Resolved,"Time spent (min)",Rating,"Rating comment",Link', $this->get('/ticket/export')->streamedContent());
        $this->assertStringContainsString(',60,,,http', $this->get('/ticket/export')->streamedContent());
        $this->assertStringNotContainsString('Time spent', $this->actingAs($requester)->get('/ticket/export')->streamedContent());
    }

    /**
     * @return array<string, array{string, int|null}>
     */
    public static function durations(): array
    {
        return [
            'minutes' => ['45', 45],
            'minutes with unit' => ['45 min', 45],
            'hours' => ['2h', 120],
            'decimal hours' => ['1.5h', 90],
            'hours and minutes' => ['1h 30m', 90],
            'clock' => ['1:30', 90],
            'zero' => ['0', null],
            'more than a day' => ['25h', null],
            'words' => ['soon', null],
        ];
    }

    #[DataProvider('durations')]
    public function test_time_is_read_from_what_people_type(string $typed, ?int $minutes): void
    {
        $this->assertSame($minutes, TicketTimeEntry::parseMinutes($typed));
    }
}
