<?php

namespace Tests\Feature;

use App\Mail\FortValeEmail;
use App\Models\SavedTicketView;
use App\Models\Ticket;
use App\Models\TicketFollower;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class TicketFollowAndSavedViewsTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->withoutDefer();
        config(['fortvale.actions.path' => storage_path('framework/testing/no-shared-actions')]);

        $this->me = User::factory()->withPermissions('tickets.view_all', 'tickets.edit')->create(['name' => 'Alex Morgan', 'email' => 'alex@fortvale.test']);
        $this->actingAs($this->me);
    }

    // Following

    public function test_a_ticket_can_be_followed_and_unfollowed(): void
    {
        $ticket = Ticket::factory()->create();

        $this->get(route('tickets.show', $ticket))->assertSee('Follow');
        $this->post(route('tickets.follow', $ticket))->assertSessionHas('status');
        $this->post(route('tickets.follow', $ticket)); // following twice is still once

        $this->assertSame(1, $ticket->followers()->count());
        $this->get(route('tickets.show', $ticket))->assertSee('aria-pressed="true"', false)->assertSee('1 person following.');

        $this->delete(route('tickets.unfollow', $ticket));
        $this->assertFalse($ticket->isFollowedBy($this->me));
    }

    public function test_tickets_you_may_not_see_cannot_be_followed(): void
    {
        $person = User::factory()->create();
        $ticket = Ticket::factory()->create();

        $this->actingAs($person)->post(route('tickets.follow', $ticket))->assertNotFound();

        $this->assertSame(0, TicketFollower::count());
    }

    public function test_followers_get_reply_and_status_emails_but_not_their_own(): void
    {
        $sam = User::factory()->withPermissions('tickets.view_all', 'tickets.edit')->create(['email' => 'sam@fortvale.test']);
        $ticket = Ticket::factory()->create();
        TicketFollower::factory()->create(['ticket_id' => $ticket->id, 'user_id' => $sam->id]);
        TicketFollower::factory()->create(['ticket_id' => $ticket->id, 'user_id' => $this->me->id]);

        $this->post(route('tickets.comment', $ticket), ['body' => 'New part ordered.']);
        $this->patch(route('tickets.update', $ticket), ['status' => 'waiting']);

        Mail::assertSent(FortValeEmail::class, fn (FortValeEmail $mail) => $mail->hasTo('sam@fortvale.test') && str_contains($mail->text, 'New part ordered.'));
        $this->assertSame(2, Mail::sent(FortValeEmail::class, fn (FortValeEmail $mail) => $mail->hasTo('sam@fortvale.test'))->count());
        Mail::assertNotSent(FortValeEmail::class, fn (FortValeEmail $mail) => $mail->hasTo('alex@fortvale.test'));
    }

    public function test_followers_who_can_no_longer_see_the_ticket_get_no_email(): void
    {
        $formerHelper = User::factory()->create(['email' => 'former@fortvale.test']);
        $ticket = Ticket::factory()->create();
        TicketFollower::factory()->create(['ticket_id' => $ticket->id, 'user_id' => $formerHelper->id]);

        $this->post(route('tickets.comment', $ticket), ['body' => 'Done.']);

        Mail::assertNotSent(FortValeEmail::class, fn (FortValeEmail $mail) => $mail->hasTo('former@fortvale.test'));
    }

    public function test_the_list_shows_the_tickets_you_follow(): void
    {
        $followed = Ticket::factory()->create(['subject' => 'Followed one']);
        Ticket::factory()->create(['subject' => 'Not followed']);
        TicketFollower::factory()->create(['ticket_id' => $followed->id, 'user_id' => $this->me->id]);

        $this->get('/ticket?following=me')
            ->assertSee('Tickets you follow')
            ->assertSee('Followed one')
            ->assertDontSee('Not followed');
    }

    // Saved views

    public function test_the_current_filters_can_be_saved_and_opened_again(): void
    {
        $this->post(route('tickets.views.store'), [
            'name' => 'Urgent IT',
            'filters' => ['priority' => 'urgent', 'category' => 'it', 'sort' => 'due', 'evil' => 'x', 'q' => ''],
        ])->assertRedirect(route('tickets.index', ['priority' => 'urgent', 'category' => 'it', 'sort' => 'due']));

        $view = SavedTicketView::sole();
        $this->assertSame($this->me->id, $view->user_id);
        $this->assertSame(['priority' => 'urgent', 'category' => 'it', 'sort' => 'due'], $view->filters);

        $this->get('/ticket?priority=high')->assertSee('Urgent IT')->assertSee('Save this view');
        $this->get($view->url())->assertSeeInOrder(['view-chip has-delete is-active', 'Urgent IT'], false)->assertDontSee('Save this view');
    }

    public function test_saved_views_are_personal(): void
    {
        $theirs = SavedTicketView::factory()->create(['name' => 'Their secret list']);

        $this->get('/ticket')->assertDontSee('Their secret list');
        $this->delete(route('tickets.views.destroy', $theirs))->assertNotFound();
        $this->assertModelExists($theirs);

        $mine = SavedTicketView::factory()->create(['user_id' => $this->me->id]);
        $this->delete(route('tickets.views.destroy', $mine))->assertSessionHas('status');
        $this->assertModelMissing($mine);
    }

    public function test_saved_views_need_a_name_and_have_a_limit(): void
    {
        $this->post(route('tickets.views.store'), ['name' => '', 'filters' => ['priority' => 'high']])->assertSessionHasErrors('name');

        SavedTicketView::factory()->count(SavedTicketView::MAX_PER_PERSON)->create(['user_id' => $this->me->id]);
        $this->post(route('tickets.views.store'), ['name' => 'One more', 'filters' => ['priority' => 'high']])->assertSessionHasErrors('name');

        $this->assertSame(SavedTicketView::MAX_PER_PERSON, SavedTicketView::count());
    }
}
