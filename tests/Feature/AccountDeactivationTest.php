<?php

namespace Tests\Feature;

use App\Models\AccessChange;
use App\Models\AiToken;
use App\Models\LeaverChecklist;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountDeactivationTest extends TestCase
{
    use RefreshDatabase;

    /** Everything on the Tags page. */
    private const ADMIN = [
        'tags.view', 'tags.create', 'tags.edit', 'tags.delete',
        'departments.view', 'departments.create', 'departments.edit', 'departments.delete',
        'people.view', 'people.create', 'people.edit',
    ];

    private User $admin;

    private User $tom;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-16 09:00:00');
        $this->admin = User::factory()->withPermissions(...self::ADMIN)->create(['name' => 'Alex Morgan']);
        $this->tom = User::factory()->create(['name' => 'Tom Achebe', 'email' => 'tom@fortvale.test']);
    }

    public function test_a_deactivated_person_cannot_sign_in_until_reactivated(): void
    {
        $this->actingAs($this->admin)->get(route('people.edit', $this->tom))->assertSee('Deactivate account');
        $this->post(route('people.deactivate', $this->tom))
            ->assertRedirect(route('people.edit', $this->tom))
            ->assertSessionHas('status', 'Tom Achebe’s account is deactivated. They can no longer sign in.');
        $this->assertNotNull($this->tom->fresh()->deactivated_at);
        $this->get(route('people.edit', $this->tom))->assertSee('Reactivate account')->assertSee('Deactivated');

        auth()->logout();
        $this->post('/login', ['email' => 'tom@fortvale.test', 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'This account has been deactivated. Ask whoever looks after people in Fort Vale if you need it back.']);
        $this->assertGuest();
        $this->post('/login', ['email' => 'tom@fortvale.test', 'password' => 'wrong'])
            ->assertSessionHasErrors(['email' => 'That email and password don’t match.']);

        $this->actingAs($this->admin)->post(route('people.reactivate', $this->tom))->assertSessionHas('status', 'Tom Achebe’s account is active again. They can sign in with their old password.');
        auth()->logout();
        $this->post('/login', ['email' => 'tom@fortvale.test', 'password' => 'password'])->assertRedirect();
        $this->assertAuthenticatedAs($this->tom);
    }

    public function test_deactivating_needs_people_edit(): void
    {
        $viewer = User::factory()->withPermissions('people.view')->create();

        $this->actingAs($viewer)->post(route('people.deactivate', $this->tom))->assertForbidden();
        $this->assertTrue($this->tom->fresh()->isActive());
    }

    public function test_someone_signed_in_is_signed_out_on_their_next_click(): void
    {
        $this->actingAs($this->tom)->get('/')->assertOk();

        $this->tom->deactivate();

        $this->get('/')->assertRedirect(route('login'))->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_their_ai_tokens_and_calendar_link_stop_working(): void
    {
        $this->tom->tags()->attach(Tag::factory()->granting('ai.connect')->create());
        $plain = AiToken::issue($this->tom, 'Laptop')['plain'];
        $calendarToken = $this->tom->newCalendarToken();
        $mcp = fn () => $this->postJson('/mcp/fortvale', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], ['Authorization' => 'Bearer '.$plain, 'Accept' => 'application/json, text/event-stream']);

        $mcp()->assertOk();
        $this->get(route('calendar.feed', $calendarToken))->assertOk();

        $this->tom->deactivate();

        $mcp()->assertUnauthorized();
        $this->get(route('calendar.feed', $calendarToken))->assertNotFound();
    }

    public function test_you_cannot_deactivate_yourself_or_the_last_person_who_manages_access(): void
    {
        $this->actingAs($this->admin)->get(route('people.edit', $this->admin))->assertDontSee('Deactivate account');
        $this->post(route('people.deactivate', $this->admin))->assertSessionHasErrors('account');
        $this->assertTrue($this->admin->fresh()->isActive());

        $hr = User::factory()->withPermissions('people.view', 'people.edit')->create();
        $this->actingAs($hr)->post(route('people.deactivate', $this->admin))
            ->assertSessionHasErrors(['account' => 'This would leave nobody who can edit both tags and people, so it wasn’t saved.']);
        $this->assertTrue($this->admin->fresh()->isActive());

        // A deactivated manager doesn't count as someone who can still manage access.
        $other = User::factory()->withPermissions(...self::ADMIN)->create();
        $other->deactivate();
        $this->post(route('people.deactivate', $this->admin))->assertSessionHasErrors('account');
    }

    public function test_the_tags_page_lists_deactivated_people_separately(): void
    {
        $this->tom->deactivate();

        $page = $this->actingAs($this->admin)->get(route('tags.index'))->assertOk();
        $page->assertSeeInOrder(['id="people-title"', 'Alex Morgan', 'Deactivated accounts', 'Tom Achebe'], false);
    }

    public function test_deactivated_people_get_no_notification_emails_and_leave_the_directory_and_pickers(): void
    {
        $this->tom->tags()->attach(Tag::factory()->granting('couriers.edit')->create());
        $this->assertTrue(User::whoCan('couriers.edit')->contains($this->tom));

        $this->tom->deactivate();

        $this->assertFalse(User::whoCan('couriers.edit')->contains($this->tom));
        $viewer = User::factory()->withPermissions('directory.view')->create();
        $this->actingAs($viewer)->get(route('directory.index'))->assertOk()->assertDontSee('Tom Achebe');
        $this->get(route('directory.org-chart'))->assertOk()->assertDontSee('Tom Achebe');

        $sam = User::factory()->create(['name' => 'Sam Okafor']);
        $this->actingAs($this->admin)->get(route('people.edit', $sam))->assertDontSee('Tom Achebe');
        $sam->update(['manager_id' => $this->tom->id]);
        $this->get(route('people.edit', $sam))->assertSee('Tom Achebe');
    }

    public function test_deactivating_lists_what_still_needs_handing_over(): void
    {
        Ticket::factory()->count(2)->create(['assignee_id' => $this->tom->id]);
        User::factory()->create(['manager_id' => $this->tom->id]);

        $this->actingAs($this->admin)->post(route('people.deactivate', $this->tom))
            ->assertSessionHas('status', 'Tom Achebe’s account is deactivated. They can no longer sign in. To hand over: 2 open tickets still assigned to them, and 1 person still reports to them.');
    }

    public function test_leavers_are_deactivated_the_day_after_their_leaving_date_once(): void
    {
        $leaving = LeaverChecklist::create(['user_id' => $this->tom->id, 'leaves_on' => '2026-12-16']);
        $later = LeaverChecklist::create(['user_id' => User::factory()->create()->id, 'leaves_on' => '2026-12-20']);

        $this->artisan('people:deactivate-leavers')->expectsOutput('Deactivated 0 accounts.')->assertSuccessful();
        $this->assertTrue($this->tom->fresh()->isActive());

        $this->travelTo('2026-12-17 00:30:00');
        $this->artisan('people:deactivate-leavers')->expectsOutput('Deactivated 1 account.')->assertSuccessful();
        $this->assertFalse($this->tom->fresh()->isActive());
        $this->assertTrue($later->user->fresh()->isActive());
        $this->assertNotNull($leaving->fresh()->account_deactivated_at);
        $change = AccessChange::sole();
        $this->assertSame(['deactivated', null], [$change->action, $change->user_id]);

        // Reactivated by hand afterwards: the next run leaves them alone.
        $this->tom->reactivate();
        $this->travelTo('2026-12-18 00:30:00');
        $this->artisan('people:deactivate-leavers')->expectsOutput('Deactivated 0 accounts.')->assertSuccessful();
        $this->assertTrue($this->tom->fresh()->isActive());
    }

    public function test_a_leaver_who_is_the_last_access_manager_is_not_deactivated(): void
    {
        LeaverChecklist::create(['user_id' => $this->admin->id, 'leaves_on' => '2026-12-15']);

        $this->artisan('people:deactivate-leavers')
            ->expectsOutput('Alex Morgan wasn’t deactivated: nobody else could then manage tags and people.')
            ->assertSuccessful();
        $this->assertTrue($this->admin->fresh()->isActive());
    }
}
