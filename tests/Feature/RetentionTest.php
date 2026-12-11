<?php

namespace Tests\Feature;

use App\Models\RetentionRule;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RetentionTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_schedule_is_kept_reviewed_and_disposals_are_logged(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $officer = User::factory()->withPermissions('retention.view', 'retention.create', 'retention.edit')->create();
        $helena = User::factory()->withPermissions('retention.view')->create(['name' => 'Helena Brandt']);
        $witness = User::factory()->create(['name' => 'Derek Lamar']);

        $this->actingAs($officer)->post(route('retention.store'), ['record' => '', 'category' => 'finance', 'keep_for' => 6, 'keep_unit' => 'years', 'from_event' => '', 'disposal' => 'shred'])
            ->assertSessionHasErrors(['record' => 'Say which records, e.g. “Payroll records”.', 'from_event' => 'Say when the clock starts, e.g. “the end of the tax year”.']);
        $this->post(route('retention.store'), ['record' => 'Payroll records', 'category' => 'finance', 'keep_for' => 101, 'keep_unit' => 'years', 'from_event' => 'the end of the tax year', 'disposal' => 'shred'])
            ->assertSessionHasErrors(['keep_for' => 'Keep records for at most 100 years; choose “Archive permanently” for longer.']);
        $this->post(route('retention.store'), ['record' => 'Payroll records', 'category' => 'finance', 'keep_for' => 6, 'keep_unit' => 'years', 'from_event' => 'the end of the tax year', 'reason' => 'HMRC can ask for six years.', 'disposal' => 'shred', 'dispose_every_months' => 12, 'owner_id' => $helena->id])
            ->assertSessionHas('status', 'Added Payroll records to the schedule.');
        $this->post(route('retention.store'), ['record' => 'CCTV footage', 'category' => 'security', 'keep_for' => 30, 'keep_unit' => 'months', 'from_event' => 'recording', 'disposal' => 'delete']);
        [$payroll, $cctv] = RetentionRule::orderBy('id')->get()->all();
        $this->assertSame([72, 30], [$payroll->keep_months, $cctv->keep_months]);

        $this->get(route('retention.index'))->assertOk()
            ->assertSeeInOrder(['Disposals due', '1', 'Reviews due', '0', 'Finance', 'Payroll records', '6 years', 'the end of the tax year', 'Confidential shredding', 'Helena Brandt', '10 Dec 2026', 'Security and CCTV', 'CCTV footage', '30 months', 'as they fall due']);
        $this->get(route('retention.index', ['category' => 'security']))->assertSee('CCTV footage')->assertDontSee('Payroll records');

        // The owner records the disposal without edit rights; a witness has to be someone else.
        $this->actingAs($helena)->get(route('retention.show', $payroll))->assertSee('Record a disposal')->assertDontSee('Reviewed: still right');
        $this->post(route('retention.dispose', $payroll), ['what' => 'Payroll 2019–20', 'disposed_on' => '2026-12-09', 'method' => 'shred', 'witnessed_by_id' => $helena->id])
            ->assertSessionHasErrors(['witnessed_by_id' => 'A witness has to be someone else.'], errorBag: 'dispose');
        $this->post(route('retention.dispose', $payroll), ['what' => 'Payroll 2019–20', 'disposed_on' => '2026-12-09', 'method' => 'shred', 'certificate_reference' => 'SH-88102', 'witnessed_by_id' => $witness->id])
            ->assertSessionHas('status', 'Disposal recorded. Next one due by 9 Dec 2027.');
        $this->post(route('retention.dispose', $cctv), ['what' => 'x', 'disposed_on' => '2026-12-09', 'method' => 'delete'])->assertForbidden();
        $this->get(route('retention.show', $payroll))->assertSeeInOrder(['9 Dec 2026', 'Payroll 2019–20', 'Certificate SH-88102', 'Confidential shredding', 'Helena Brandt', 'Derek Lamar']);

        $this->travelTo('2027-12-11 10:00:00');
        $this->actingAs($officer)->get(route('retention.index'))->assertSeeInOrder(['Disposals due', '1', 'Reviews due', '2']);
        $this->post(route('retention.review', $cctv))->assertSessionHas('status', 'Marked as reviewed. Next review by 11 Dec 2028.');
        $this->put(route('retention.update', $payroll), ['record' => 'Payroll records', 'category' => 'finance', 'keep_for' => 7, 'keep_unit' => 'years', 'from_event' => 'the end of the tax year', 'disposal' => 'shred', 'dispose_every_months' => 12])
            ->assertSessionHas('status', 'Saved and marked as reviewed today.');
        $this->assertSame([84, '2027-12-11'], [$payroll->fresh()->keep_months, $payroll->fresh()->last_reviewed_on->toDateString()]);
    }

    public function test_reading_the_schedule_does_not_allow_changing_it(): void
    {
        Tag::everyone()->update(['permissions' => []]);
        $rule = RetentionRule::create(['record' => 'Accident book', 'category' => 'health_safety', 'keep_months' => 36, 'from_event' => 'the last entry', 'disposal' => 'shred']);

        $this->actingAs(User::factory()->create())->get(route('retention.index'))->assertForbidden();
        $this->actingAs(User::factory()->withPermissions('retention.view')->create())->get(route('retention.show', $rule))->assertOk()->assertSee('3 years')->assertDontSee('Record a disposal');
        $this->post(route('retention.review', $rule))->assertForbidden();
        $this->get(route('retention.create'))->assertForbidden();
        $this->post(route('retention.dispose', $rule), ['what' => 'x', 'disposed_on' => today()->toDateString(), 'method' => 'shred'])->assertForbidden();
    }
}
