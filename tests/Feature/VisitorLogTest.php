<?php

namespace Tests\Feature;

use App\Mail\FortValeEmail;
use App\Models\User;
use App\Models\Visitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class VisitorLogTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    private User $host;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->withoutDefer();
        $this->travelTo('2026-12-03 10:00:00');
        $this->me = User::factory()->withPermissions('visitors.view', 'visitors.create', 'visitors.edit')->create(['name' => 'Reception Desk']);
        $this->host = User::factory()->create(['name' => 'Helena Brandt', 'email' => 'helena@fortvale.test']);
        $this->actingAs($this->me);
    }

    public function test_a_visitor_can_be_registered_and_later_signed_in_which_emails_the_host(): void
    {
        $this->post(route('visitors.store'), ['name' => 'Jo Lindqvist', 'company' => 'Nordic Boilers', 'host_id' => $this->host->id, 'purpose' => 'Boiler service', 'expected_at' => '2026-12-03T14:00'])
            ->assertRedirect(route('visitors.index', ['view' => 'expected']));

        $visitor = Visitor::sole();
        $this->assertTrue($visitor->isExpected());
        $this->assertSame($this->me->id, $visitor->registered_by_id);
        Mail::assertNothingSent();
        $this->get(route('visitors.index'))->assertSee('Jo Lindqvist')->assertSee('Expected 14:00');

        $this->post(route('visitors.sign-in', $visitor), ['badge' => 'V-104'])->assertSessionHas('status', 'Jo Lindqvist is signed in. We’ve let Helena Brandt know.');

        $visitor->refresh();
        $this->assertTrue($visitor->isOnSite());
        $this->assertSame('V-104', $visitor->badge);
        Mail::assertSent(FortValeEmail::class, fn (FortValeEmail $mail) => $mail->hasTo('helena@fortvale.test')
            && $mail->emailSubject === 'Jo Lindqvist has arrived'
            && str_contains($mail->text, 'Company: Nordic Boilers')
            && str_contains($mail->text, 'Badge: V-104'));
        $this->get(route('visitors.index', ['view' => 'on_site']))->assertSee('On site since 10:00');
    }

    public function test_a_walk_in_is_signed_in_straight_away_unless_the_host_turned_the_email_off(): void
    {
        $this->host->update(['email_preferences' => ['visitor_arrived' => false]]);

        $this->post(route('visitors.store'), ['name' => 'Courier', 'host_id' => $this->host->id, 'arrived_now' => '1']);

        $this->assertTrue(Visitor::sole()->isOnSite());
        Mail::assertNothingSent();
    }

    public function test_signing_out_and_the_tabs(): void
    {
        $onSite = Visitor::factory()->onSite()->create(['name' => 'On Site Olga']);
        Visitor::factory()->create(['name' => 'Expected Eve', 'expected_at' => '2026-12-03 15:00:00']);
        Visitor::factory()->create(['name' => 'Next Week Ned', 'expected_at' => '2026-12-10 09:00:00']);
        Visitor::factory()->left()->create(['name' => 'Gone Gus', 'arrived_at' => '2026-12-01 09:00:00', 'left_at' => '2026-12-01 11:00:00']);
        Visitor::factory()->create(['name' => 'Forgot Fred', 'arrived_at' => '2026-12-02 09:00:00']);

        $this->get(route('visitors.index'))
            ->assertSeeInOrder(['Forgot Fred', 'Still signed in since 2 Dec', 'On Site Olga', 'Expected Eve'])
            ->assertDontSee('Next Week Ned')->assertDontSee('Gone Gus');
        $this->get(route('visitors.index', ['view' => 'expected']))->assertSeeInOrder(['Expected Eve', 'Next Week Ned'])->assertDontSee('On Site Olga');
        $this->get(route('visitors.index', ['view' => 'all', 'q' => 'gone gus']))->assertSee('Gone Gus')->assertDontSee('Expected Eve');

        $this->post(route('visitors.sign-out', $onSite))->assertSessionHas('status', 'On Site Olga is signed out.');
        $this->assertTrue($onSite->fresh()->hasLeft());
        $this->post(route('visitors.sign-out', $onSite))->assertSessionHas('status', 'On Site Olga isn’t signed in.');
    }

    public function test_the_export_keeps_formulas_as_text(): void
    {
        Visitor::factory()->create(['name' => '=cmd()', 'company' => 'Acme', 'host_id' => $this->host->id]);

        $csv = $this->get(route('visitors.export'))->assertDownload('visitors-2026-12-03.csv')->streamedContent();

        $this->assertStringStartsWith('Visitor,Company,Host,Purpose,Badge,Expected,Arrived,Left,"Registered by"', $csv);
        $this->assertStringContainsString("'=cmd()", $csv);
        $this->assertStringContainsString('"Helena Brandt"', $csv);
    }

    public function test_each_action_needs_its_permission(): void
    {
        $visitor = Visitor::factory()->create();
        $viewer = User::factory()->withPermissions('visitors.view')->create();

        $this->actingAs(User::factory()->create())->get(route('visitors.index'))->assertForbidden();
        $this->actingAs($viewer)->get(route('visitors.index'))->assertOk()->assertDontSee('Register a visitor')->assertDontSee('Sign in</button>', false);
        $this->post(route('visitors.store'), ['name' => 'X'])->assertForbidden();
        $this->post(route('visitors.sign-in', $visitor))->assertForbidden();
        $this->delete(route('visitors.destroy', $visitor))->assertForbidden();

        $this->actingAs($this->me)->delete(route('visitors.destroy', $visitor))->assertForbidden();
        $admin = User::factory()->withPermissions('visitors.view', 'visitors.delete')->create();
        $this->actingAs($admin)->delete(route('visitors.destroy', $visitor))->assertRedirect();
        $this->assertModelMissing($visitor);
    }

    public function test_a_visit_can_be_edited(): void
    {
        $visitor = Visitor::factory()->create(['name' => 'Jo']);

        $this->get(route('visitors.edit', $visitor))->assertOk()->assertSee('value="Jo"', false);
        $this->put(route('visitors.update', $visitor), ['name' => 'Jo Lindqvist', 'company' => '', 'host_id' => ''])->assertRedirect();

        $this->assertSame('Jo Lindqvist', $visitor->fresh()->name);
        $this->assertNull($visitor->fresh()->host_id);
    }

    public function test_a_double_click_on_sign_in_emails_the_host_once(): void
    {
        $visitor = Visitor::factory()->create(['name' => 'Jo Lindqvist', 'host_id' => $this->host->id]);

        // The first click signs them in while the second is on its way.
        $this->meanwhileOnceLoaded(Visitor::class, fn (Visitor $loaded) => Visitor::whereKey($loaded->id)->update(['arrived_at' => now(), 'badge' => 'V-104']));
        $this->post(route('visitors.sign-in', $visitor), ['badge' => 'V-200'])->assertSessionHas('status', 'Jo Lindqvist is already signed in.');

        $this->assertSame('V-104', $visitor->fresh()->badge);
        Mail::assertNothingSent();
    }
}
