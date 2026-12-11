<?php

namespace Tests\Feature;

use App\Models\Audit;
use App\Models\AuditFinding;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_audit_is_planned_recorded_and_its_findings_followed_to_closure(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $auditor = User::factory()->withPermissions('audits.view', 'audits.create', 'audits.edit')->create(['name' => 'Derek Lamar']);
        $priya = User::factory()->withPermissions('audits.view')->create(['name' => 'Priya Natarajan']);
        $someone = User::factory()->withPermissions('audits.view')->create();

        $this->actingAs($auditor)->post(route('audits.store'), ['title' => '', 'planned_on' => '2026-12-15'])
            ->assertSessionHasErrors(['title' => 'Say what’s being audited, e.g. “Goods-in and receiving”.']);
        $this->post(route('audits.store'), ['title' => 'Goods-in and receiving', 'standard' => 'ISO 9001 clause 8.6', 'planned_on' => '2026-12-15', 'lead_auditor_id' => $auditor->id])
            ->assertSessionHas('status', 'Planned for 15 Dec 2026.');
        $audit = Audit::sole();

        $this->travelTo('2026-12-16 10:00:00');
        $this->get(route('audits.index'))->assertOk()->assertSeeInOrder(['0 of 1 done', 'Goods-in and receiving', 'ISO 9001 clause 8.6', 'Derek Lamar', '15 Dec 2026']);
        $this->post(route('audits.complete', $audit), ['done_on' => '2026-12-16', 'summary' => ''])
            ->assertSessionHasErrors(['summary' => 'Sum up what was looked at and how it went.'], errorBag: 'complete');
        $this->post(route('audits.complete', $audit), ['done_on' => '2026-12-16', 'summary' => 'Sampled 20 deliveries. Mostly sound.'])
            ->assertSessionHas('status', 'Recorded as done. Add what it found below.');
        $this->post(route('audits.complete', $audit), ['done_on' => '2026-12-16', 'summary' => 'Again'])->assertStatus(409);

        $this->post(route('audits.findings.store', $audit), ['kind' => 'major', 'description' => 'Two deliveries booked in without a check.'])
            ->assertSessionHasErrors(['owner_id' => 'A nonconformity needs someone to put it right.', 'due_on' => 'A nonconformity needs a date to be put right by.'], errorBag: 'finding');
        $this->post(route('audits.findings.store', $audit), ['kind' => 'major', 'description' => 'Two deliveries booked in without a check.', 'owner_id' => $priya->id, 'due_on' => '2027-01-15'])
            ->assertSessionHas('status', 'Finding added.');
        $this->post(route('audits.findings.store', $audit), ['kind' => 'opportunity', 'description' => 'Photos of damaged goods could go straight on the delivery.']);
        [$major, $idea] = AuditFinding::orderBy('id')->get()->all();
        $this->assertSame('Audit finding for you: Major nonconformity', $priya->notifications->sole()->data['title']);

        $this->get(route('audits.index', ['tab' => 'done']))->assertSeeInOrder(['Goods-in and receiving', '16 Dec 2026', '2', '(2 open)']);
        $this->actingAs($someone)->post(route('audits.findings.close', [$audit, $major]), ['closure_note' => 'x'])->assertForbidden();

        $this->travelTo('2027-01-16 10:00:00');
        $this->actingAs($priya)->get(route('audits.index', ['tab' => 'findings']))->assertSeeInOrder(['Overdue findings', '1', 'Two deliveries booked in without a check.', 'Major nonconformity', 'Goods-in and receiving', 'Priya Natarajan', '15 Jan 2027', 'Photos of damaged goods']);
        $this->post(route('audits.findings.close', [$audit, $major]), ['closure_note' => ''])
            ->assertSessionHasErrors(['closure_note' => 'Say what was done to put it right.'], errorBag: 'close'.$major->id);
        $this->post(route('audits.findings.close', [$audit, $major]), ['closure_note' => 'Goods-in checklist is now required before booking in.'])->assertSessionHas('status', 'Finding closed.');
        $this->post(route('audits.findings.close', [$audit, $major]), ['closure_note' => 'Again'])->assertStatus(409);
        $this->post(route('audits.findings.close', [$audit, $idea]), ['closure_note' => 'x'])->assertForbidden();
        $this->post(route('audits.complete', $audit), ['done_on' => '2027-01-16', 'summary' => 'x'])->assertForbidden();
        $this->get(route('audits.show', $audit))->assertSeeInOrder(['Photos of damaged goods', 'Open', 'Two deliveries booked in', 'Closed: Goods-in checklist is now required', 'Closed', '16 Jan 2027', 'Priya Natarajan']);

        $other = Audit::create(['title' => 'Key register', 'planned_on' => '2027-02-01', 'status' => 'planned']);
        $this->actingAs($auditor)->post(route('audits.findings.close', [$other, $idea]), ['closure_note' => 'x'])->assertNotFound();
        $this->post(route('audits.cancel', $other))->assertRedirect(route('audits.index'));
        $this->post(route('audits.findings.store', $other), ['kind' => 'observation', 'description' => 'x'])->assertStatus(409);
    }

    public function test_the_programme_needs_permission_to_see_and_plan(): void
    {
        Tag::everyone()->update(['permissions' => []]);

        $this->actingAs(User::factory()->create())->get(route('audits.index'))->assertForbidden();
        $this->actingAs(User::factory()->withPermissions('audits.view')->create())->get(route('audits.index'))->assertOk()->assertDontSee('Plan an audit');
        $this->post(route('audits.store'), ['title' => 'X', 'planned_on' => today()->toDateString()])->assertForbidden();
    }
}
