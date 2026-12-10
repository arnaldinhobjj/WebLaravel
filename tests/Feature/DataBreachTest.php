<?php

namespace Tests\Feature;

use App\Models\DataBreach;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DataBreachTest extends TestCase
{
    use RefreshDatabase;

    public function test_anyone_reports_a_breach_and_the_handler_reports_it_to_the_regulator_before_closing_it(): void
    {
        $this->travelTo('2026-12-07 09:00:00');
        $handler = User::factory()->withPermissions('breaches.view', 'breaches.create', 'breaches.manage')->create();
        $sam = User::factory()->withPermissions('breaches.view', 'breaches.create')->create(['name' => 'Sam Okafor']);
        $other = User::factory()->withPermissions('breaches.view', 'breaches.create')->create();

        $response = $this->actingAs($sam)->post(route('data-breaches.store'), ['title' => 'Payroll file emailed to a supplier', 'discovered_at' => '2026-12-07T08:30', 'description' => 'Sent the November payroll export to Nordic Fixings by mistake.', 'people_affected' => 48]);
        $breach = DataBreach::sole();
        $response->assertSessionHas('status', "Thanks. {$breach->reference()} has gone to the people who handle breaches.");
        $this->assertSame('Possible data breach: Payroll file emailed to a supplier', $handler->notifications->sole()->data['title']);
        $this->get(route('data-breaches.show', $breach))->assertOk()->assertSee('assess and, if needed, report by Thu 10 Dec, 08:30')->assertDontSee('Assess the risk');
        $this->post(route('data-breaches.assess', $breach), ['risk' => 'high'])->assertForbidden();
        $this->actingAs($other)->get(route('data-breaches.show', $breach))->assertNotFound();
        $this->get(route('data-breaches.index'))->assertOk()->assertDontSee('Payroll file');

        $this->actingAs($handler)->post(route('data-breaches.close', $breach), ['lessons' => 'Check recipients.'])
            ->assertSessionHasErrors(['lessons' => 'Before closing it: assess the risk. Record when it was contained.'], errorBag: 'close');
        $this->post(route('data-breaches.assess', $breach), ['risk' => 'unlikely'])
            ->assertSessionHasErrors(['risk_reason' => 'Say why it isn’t being reported: the regulator can ask.'], errorBag: 'assess');
        $this->post(route('data-breaches.assess', $breach), ['risk' => 'high', 'data_affected' => 'Names, NI numbers and bank details'])
            ->assertSessionHas('status', 'Assessed. Report it to the regulator by Thu 10 Dec, 08:30 and tell the people affected.');
        $this->post(route('data-breaches.contain', $breach), ['contained_at' => '2026-12-07T08:50'])->assertSessionHas('status', 'Marked as contained.');

        $this->travelTo('2026-12-10 10:00:00');
        $this->get(route('data-breaches.index'))->assertSeeInOrder(['Past 72 hours', '1', $breach->reference(), 'A high risk to people’s rights', 'by 10 Dec, 08:30']);
        $this->post(route('data-breaches.report', $breach), ['reported_at' => '2026-12-10T09:45', 'regulator_reference' => 'IC-123456'])
            ->assertSessionHasErrors(['late_reason' => 'That’s more than 72 hours after it was discovered: say why it was late.'], errorBag: 'report');
        $this->post(route('data-breaches.report', $breach), ['reported_at' => '2026-12-10T09:45', 'regulator_reference' => 'IC-123456', 'late_reason' => 'The supplier took two days to confirm they had deleted it.'])
            ->assertSessionHas('status', 'Recorded as reported.');
        $this->post(route('data-breaches.close', $breach), ['lessons' => 'Check recipients.'])
            ->assertSessionHasErrors(['lessons' => 'Before closing it: tell the people affected.'], errorBag: 'close');
        $this->post(route('data-breaches.tell', $breach), ['people_told_on' => '2026-12-10'])->assertSessionHas('status', 'Recorded that the people affected were told.');
        $this->post(route('data-breaches.close', $breach), ['lessons' => 'Payroll exports now go through the shared drive, never email.'])->assertSessionHas('status', 'Closed.');

        $this->assertSame(['closed', 'IC-123456', '2026-12-10'], [$breach->fresh()->status, $breach->fresh()->regulator_reference, $breach->fresh()->closed_on->toDateString()]);
        $this->post(route('data-breaches.assess', $breach), ['risk' => 'risk'])->assertStatus(409);
        $this->actingAs($sam)->get(route('data-breaches.show', $breach))->assertOk()->assertSee('Payroll exports now go through the shared drive');
    }

    public function test_a_breach_unlikely_to_risk_anyone_is_not_reported(): void
    {
        $this->travelTo('2026-12-07 09:00:00');
        $handler = User::factory()->withPermissions('breaches.view', 'breaches.manage')->create();
        $breach = DataBreach::create(['title' => 'Visitor book left on the desk', 'discovered_at' => now()->subHour(), 'description' => 'Overnight, in a locked building.', 'status' => 'open']);

        $this->actingAs($handler)->post(route('data-breaches.assess', $breach), ['risk' => 'unlikely', 'risk_reason' => 'Building was locked and alarmed; nobody else was in.'])
            ->assertSessionHas('status', 'Assessed. It doesn’t need reporting.');
        $this->post(route('data-breaches.report', $breach), ['reported_at' => '2026-12-07T09:00', 'regulator_reference' => 'X'])->assertStatus(409);
        $this->post(route('data-breaches.contain', $breach), ['contained_at' => '2026-12-07T08:55']);
        $this->post(route('data-breaches.close', $breach), ['lessons' => 'Book now goes in the drawer.'])->assertSessionHas('status', 'Closed.');
    }

    public function test_a_breach_reassessed_while_it_is_being_closed_stays_open(): void
    {
        $this->travelTo('2026-12-07 09:00:00');
        $handler = User::factory()->withPermissions('breaches.view', 'breaches.manage')->create();
        $breach = DataBreach::create(['title' => 'Payslips emailed to the wrong team', 'discovered_at' => now()->subHour(), 'description' => 'Sent to the whole warehouse list.', 'status' => 'open',
            'risk' => 'unlikely', 'risk_reason' => 'Recalled before anyone opened it.', 'contained_at' => now()->subMinutes(30)]);
        // Another handler finds it was opened and reassesses it as high risk just after this request loads it.
        $reassessed = false;
        DataBreach::retrieved(function (DataBreach $loaded) use (&$reassessed): void {
            if (! $reassessed) {
                $reassessed = true;
                DataBreach::whereKey($loaded->id)->toBase()->update(['risk' => 'high', 'risk_reason' => null]);
            }
        });

        $this->actingAs($handler)->post(route('data-breaches.close', $breach), ['lessons' => 'Check the list before sending.'])
            ->assertSessionHasErrors(['lessons' => 'Before closing it: report it to the regulator. Tell the people affected.'], errorBag: 'close');
        $this->assertTrue($reassessed);
        $this->assertSame(['open', 'high'], [$breach->fresh()->status, $breach->fresh()->risk]);
    }

    public function test_a_breach_reassessed_as_unlikely_meanwhile_is_not_recorded_as_reported_or_told(): void
    {
        $this->travelTo('2026-12-07 09:00:00');
        $handler = User::factory()->withPermissions('breaches.view', 'breaches.manage')->create();
        $breach = DataBreach::create(['title' => 'Laptop left on a train', 'discovered_at' => now()->subHour(), 'description' => 'Staff laptop.', 'status' => 'open', 'risk' => 'high']);
        // Another handler finds it was encrypted and reassesses it just after each request loads it.
        DataBreach::retrieved(function (DataBreach $loaded): void {
            DataBreach::whereKey($loaded->id)->toBase()->update(['risk' => 'unlikely', 'risk_reason' => 'Disk was encrypted.']);
        });

        $this->actingAs($handler)->post(route('data-breaches.report', $breach), ['reported_at' => '2026-12-07T09:00', 'regulator_reference' => 'IC-1'])->assertStatus(409);
        DataBreach::whereKey($breach->id)->toBase()->update(['risk' => 'high']);
        $this->post(route('data-breaches.tell', $breach), ['people_told_on' => '2026-12-07'])->assertStatus(409);
        $this->assertSame([null, null], [$breach->fresh()->reported_at, $breach->fresh()->people_told_on]);
    }

    public function test_reporting_breaches_needs_the_permission(): void
    {
        Tag::everyone()->update(['permissions' => []]);

        $this->actingAs(User::factory()->create())->get(route('data-breaches.index'))->assertForbidden();
        $this->post(route('data-breaches.store'), ['title' => 'X', 'discovered_at' => now()->format('Y-m-d\TH:i'), 'description' => 'Y'])->assertForbidden();
    }
}
