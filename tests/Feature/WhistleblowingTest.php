<?php

namespace Tests\Feature;

use App\Models\Tag;
use App\Models\User;
use App\Models\WhistleblowingMessage;
use App\Models\WhistleblowingReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WhistleblowingTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_named_concern_is_acknowledged_discussed_and_closed_with_feedback(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $handler = User::factory()->withPermissions('whistleblowing.view', 'whistleblowing.manage')->create(['name' => 'Derek Lamar']);
        $sam = User::factory()->withPermissions('whistleblowing.view', 'whistleblowing.create')->create(['name' => 'Sam Okafor']);
        $other = User::factory()->withPermissions('whistleblowing.view', 'whistleblowing.create')->create();

        $this->actingAs($sam)->post(route('whistleblowing.store'), ['category' => 'fraud', 'summary' => '', 'details' => ''])
            ->assertSessionHasErrors(['summary' => 'Give it a short title.', 'details' => 'Say what you’ve seen or know: what, when, where and who, as far as you can.']);
        $this->post(route('whistleblowing.store'), ['category' => 'fraud', 'summary' => 'Fuel card used at weekends', 'details' => 'The yard van card is used most Saturdays when the van is parked up.'])
            ->assertSessionHas('status', fn (string $status): bool => str_ends_with($status, 'has been sent in confidence.'));
        $report = WhistleblowingReport::sole();
        $this->assertMatchesRegularExpression('/^WB-[A-Z2-9]{6}$/', $report->reference);
        $this->assertSame([$sam->id, false, null], [$report->reporter_id, $report->anonymous, $report->access_code_hash]);

        $bell = $handler->notifications->sole()->data;
        $this->assertSame(["Whistleblowing report {$report->reference}", 'Acknowledge it by Thu 17 Dec.'], [$bell['title'], $bell['detail']]);
        $this->assertStringNotContainsString('Fuel', json_encode($bell));

        $this->get(route('whistleblowing.index'))->assertSeeInOrder(['Concerns you raised by name', $report->reference, 'Fuel card used at weekends', 'Received']);
        $this->post(route('whistleblowing.acknowledge', $report))->assertForbidden();
        $this->actingAs($other)->get(route('whistleblowing.show', $report))->assertNotFound();
        $this->post(route('whistleblowing.message', $report), ['body' => 'Hi'])->assertNotFound();

        $this->actingAs($handler)->get(route('whistleblowing.index'))->assertSeeInOrder([$report->reference, 'Fuel card used at weekends', 'acknowledge by 17 Dec']);
        $this->get(route('whistleblowing.show', $report))->assertSee('by Sam Okafor');
        $this->post(route('whistleblowing.close', $report), ['outcome' => 'Done'])->assertStatus(409);
        $this->post(route('whistleblowing.acknowledge', $report))->assertSessionHas('status', 'Acknowledged. You’re handling it; give feedback by 10 Mar 2027.');
        $this->post(route('whistleblowing.acknowledge', $report))->assertStatus(409);
        $this->post(route('whistleblowing.message', $report), ['body' => 'Which Saturdays, roughly?'])->assertSessionHas('status', 'Message sent.');

        $this->actingAs($sam)->get(route('whistleblowing.show', $report))->assertSeeInOrder(['Whoever is looking into it', 'Which Saturdays, roughly?'])->assertDontSee('Derek Lamar');
        $this->post(route('whistleblowing.message', $report), ['body' => 'The last three.'])->assertSessionHas('status', 'Message sent.');
        $this->assertSame([true, $sam->id], [WhistleblowingMessage::latest('id')->first()->from_reporter, WhistleblowingMessage::latest('id')->first()->user_id]);
        $this->assertContains('New message on '.$report->reference, $handler->fresh()->notifications->pluck('data.title'));

        $this->actingAs($handler)->post(route('whistleblowing.close', $report), ['outcome' => ''])
            ->assertSessionHasErrors(['outcome' => 'Write the feedback the person who raised it will see.'], errorBag: 'close');
        $this->post(route('whistleblowing.close', $report), ['outcome' => 'Confirmed and dealt with; the card now needs a PIN and a log.'])->assertSessionHas('status', 'Closed. The person who raised it can read the feedback.');
        $this->actingAs($sam)->get(route('whistleblowing.show', $report))->assertSee('the card now needs a PIN and a log.');
        $this->post(route('whistleblowing.message', $report), ['body' => 'Thanks'])->assertStatus(409);
    }

    public function test_an_anonymous_report_stores_no_reporter_and_opens_only_with_its_code(): void
    {
        $handler = User::factory()->withPermissions('whistleblowing.view', 'whistleblowing.manage')->create();
        $sam = User::factory()->withPermissions('whistleblowing.view', 'whistleblowing.create')->create();

        $code = null;
        $this->actingAs($sam)->post(route('whistleblowing.store'), ['category' => 'safety', 'summary' => 'Guard removed from the saw', 'details' => 'The guard on the cut-off saw has been off for a week.', 'anonymous' => '1'])
            ->assertSessionHas('whistleblowing_code', function (string $given) use (&$code): bool {
                $code = $given;

                return (bool) preg_match('/^[A-Z2-9]{4}(-[A-Z2-9]{4}){3}$/', $given);
            });
        $report = WhistleblowingReport::sole();
        $this->assertSame([null, true], [$report->reporter_id, $report->anonymous]);
        $this->assertStringNotContainsString($code, json_encode($report->getAttributes()));
        $this->get(route('whistleblowing.show', $report))->assertOk()->assertSee($code);
        $this->get(route('whistleblowing.show', $report))->assertOk()->assertDontSee($code);
        $this->get(route('whistleblowing.index'))->assertDontSee($report->reference);

        $this->post(route('whistleblowing.message', $report), ['body' => 'It happened again today.'])->assertSessionHas('status', 'Message sent.');
        $this->assertNull(WhistleblowingMessage::sole()->user_id);

        // A new session needs the reference and code.
        $this->flushSession();
        $this->get(route('whistleblowing.show', $report))->assertNotFound();
        $this->post(route('whistleblowing.follow-up.open'), ['reference' => $report->reference, 'code' => 'AAAA-BBBB-CCCC-DDDD'])
            ->assertSessionHasErrors(['code' => 'That reference and code don’t match a report.']);
        $this->post(route('whistleblowing.follow-up.open'), ['reference' => strtolower($report->reference), 'code' => strtolower(str_replace('-', ' ', $code))])
            ->assertRedirect(route('whistleblowing.show', $report));
        $this->get(route('whistleblowing.show', $report))->assertOk()->assertSeeInOrder(['You', 'It happened again today.']);

        // The handler reads it in their own browser, without the code.
        $this->flushSession();
        $this->actingAs($handler)->get(route('whistleblowing.show', $report))->assertSee('by someone anonymous')->assertSee('The person who raised it');
    }

    public function test_a_handler_who_raises_a_concern_anonymously_stays_anonymous(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $handler = User::factory()->withPermissions('whistleblowing.view', 'whistleblowing.create', 'whistleblowing.manage')->create(['name' => 'Hana Okoro']);
        $colleague = User::factory()->withPermissions('whistleblowing.view', 'whistleblowing.manage')->create();

        $this->actingAs($handler)->post(route('whistleblowing.store'), ['category' => 'fraud', 'summary' => 'Invoices split', 'details' => 'Invoices are split to stay under the approval limit.', 'anonymous' => '1']);
        $report = WhistleblowingReport::sole();
        $this->get(route('whistleblowing.show', $report))->assertOk()->assertDontSee('acknowledge by');
        $this->post(route('whistleblowing.message', $report), ['body' => 'It happened again today.'])->assertSessionHas('status', 'Message sent.');
        $this->assertSame([null, true], [WhistleblowingMessage::sole()->user_id, WhistleblowingMessage::sole()->from_reporter]);
        $this->post(route('whistleblowing.acknowledge', $report))->assertForbidden();

        $this->flushSession();
        $this->actingAs($colleague)->get(route('whistleblowing.show', $report))->assertOk()
            ->assertSee('acknowledge by 17 Dec')->assertSeeInOrder(['The person who raised it', 'It happened again today.'])->assertDontSee('Hana Okoro');
    }

    public function test_raising_concerns_needs_the_permission(): void
    {
        Tag::everyone()->update(['permissions' => []]);

        $this->actingAs(User::factory()->create())->get(route('whistleblowing.index'))->assertForbidden();
        $this->actingAs(User::factory()->withPermissions('whistleblowing.view')->create())->post(route('whistleblowing.store'), ['category' => 'law', 'summary' => 'X', 'details' => 'Y'])->assertForbidden();
    }
}
