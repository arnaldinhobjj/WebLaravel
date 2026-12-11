<?php

namespace Tests\Feature;

use App\Models\PressureSystem;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PressureSystemTest extends TestCase
{
    use RefreshDatabase;

    public function test_pressure_systems_need_a_written_scheme_and_unsafe_ones_are_taken_out_of_use(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        Tag::everyone()->update(['permissions' => []]);
        $keeper = User::factory()->withPermissions('pressure.view', 'pressure.edit')->create();

        $this->actingAs($keeper)->post(route('pressure.store'), ['reference' => 'ps 1', 'name' => 'Workshop compressor', 'kind' => 'compressor', 'scheme_ref' => 'WSE-1', 'exam_months' => 26])
            ->assertSessionHasErrors(['scheme_by' => 'Say which competent person drew up the scheme.'], errorBag: 'system');
        $this->post(route('pressure.store'), ['reference' => 'ps 1', 'name' => 'Workshop compressor', 'kind' => 'compressor', 'safe_limit_bar' => 10, 'exam_months' => 26])
            ->assertSessionHas('status', 'Added PS 1. Add its written scheme of examination before it is used.');
        $system = PressureSystem::sole();
        $this->assertSame('no_scheme', $system->status());
        $this->get(route('pressure.show', $system))->assertSee('It has no written scheme of examination.')->assertDontSee('Record an examination');
        $this->post(route('pressure.examinations.store', $system), ['examined_on' => '2026-12-10', 'examiner' => 'Sentinel', 'result' => 'safe'])->assertStatus(422);

        $this->put(route('pressure.update', $system), ['reference' => 'PS 1', 'name' => 'Workshop compressor', 'kind' => 'compressor', 'safe_limit_bar' => 10, 'scheme_ref' => 'WSE-1', 'scheme_by' => 'Sentinel Engineering', 'scheme_on' => '2026-01-05', 'exam_months' => 26])
            ->assertSessionHas('status', 'Saved.');
        $this->assertSame('never', $system->fresh()->status());

        $this->post(route('pressure.examinations.store', $system), ['examined_on' => '2026-12-01', 'examiner' => 'Sentinel', 'result' => 'repairs'])
            ->assertSessionHasErrors(['repairs_by' => 'Give the date the examiner set for the repairs.', 'findings' => 'Say what the examiner found.'], errorBag: 'examination');
        $this->post(route('pressure.examinations.store', $system), ['examined_on' => '2026-12-01', 'examiner' => 'Sentinel', 'result' => 'safe', 'repairs_by' => '2027-01-01'])
            ->assertSessionHasErrors(['repairs_by' => 'Only an examination that asks for repairs has a repair date.'], errorBag: 'examination');
        $this->post(route('pressure.examinations.store', $system), ['examined_on' => '2026-12-01', 'examiner' => 'Sentinel', 'result' => 'repairs', 'repairs_by' => '2026-12-05', 'findings' => 'Drain valve seized.'])
            ->assertSessionHas('status', 'Examination saved. Repairs needed by 5 Dec 2026; mark them done here when they are.');
        $system = $system->fresh();
        $this->assertSame('repairs', $system->status());
        $this->get(route('pressure.index'))->assertSeeInOrder(['Do not use', '0', 'Repairs open', '1', 'PS 1', 'Repairs overdue since 5 Dec 2026']);

        $exam = $system->lastExamination;
        $this->post(route('pressure.repaired', [$system, $exam]), ['repairs_done_on' => '2026-11-30'])
            ->assertSessionHasErrors(['repairs_done_on' => 'The repairs can’t be done before the examination that found them.'], errorBag: 'repairs');
        $this->post(route('pressure.repaired', [$system, $exam]), ['repairs_done_on' => '2026-12-08'])->assertSessionHas('status', 'Repairs marked done.');
        $this->post(route('pressure.repaired', [$system, $exam]), ['repairs_done_on' => '2026-12-08'])->assertStatus(409);
        $this->assertSame('ok', $system->fresh()->status());
        $this->get(route('pressure.index', ['tab' => 'all']))->assertSeeInOrder(['PS 1', 'In date · next 1 Feb 2029']);

        $this->post(route('pressure.examinations.store', $system), ['examined_on' => '2026-12-10', 'examiner' => 'Sentinel', 'result' => 'unsafe', 'findings' => 'Safety valve lifts above its set pressure.'])
            ->assertSessionHas('status', 'PS 1 is unsafe. Take it out of use now, and don’t use it again until it has been repaired and examined.');
        $this->get(route('pressure.show', $system))->assertSeeInOrder(['Do not use', 'Do not use. Found unsafe on 10 Dec 2026: Safety valve lifts above its set pressure.', 'Examinations', '10 Dec 2026', 'Unsafe: do not use', '1 Dec 2026', 'Safe, with repairs needed', 'Done 8 Dec 2026']);
        $this->post(route('pressure.examinations.store', $system), ['examined_on' => '2026-12-10', 'examiner' => 'Sentinel', 'result' => 'safe', 'report_ref' => 'R-22'])
            ->assertSessionHas('status', 'Examination saved. Next one due by 10 Feb 2029.');

        // An earlier examination recorded late gives its own repair date, not the newer one's.
        $this->post(route('pressure.examinations.store', $system), ['examined_on' => '2026-11-20', 'examiner' => 'Sentinel', 'result' => 'repairs', 'repairs_by' => '2026-12-20', 'findings' => 'Gauge cracked.'])
            ->assertSessionHas('status', 'Examination saved. Repairs needed by 20 Dec 2026; mark them done here when they are.');
        $this->post(route('pressure.examinations.store', $system), ['examined_on' => '2026-11-25', 'examiner' => 'Sentinel', 'result' => 'unsafe', 'findings' => 'Corroded receiver.'])
            ->assertSessionHas('status', 'Examination saved. The one on 10 Dec 2026 is later, so it still decides whether PS 1 can be used.');
        $this->assertSame(['ok', 5], [$system->fresh()->status(), $system->examinations()->count()]);
    }

    public function test_everyone_sees_pressure_systems_but_only_keepers_change_them(): void
    {
        $system = PressureSystem::create(['reference' => 'PS 1', 'name' => 'Compressor', 'kind' => 'compressor', 'scheme_ref' => 'W-1', 'scheme_by' => 'Sentinel', 'exam_months' => 26]);
        $other = PressureSystem::create(['reference' => 'PS 2', 'name' => 'Boiler', 'kind' => 'boiler', 'scheme_ref' => 'W-2', 'scheme_by' => 'Sentinel', 'exam_months' => 14]);
        $exam = $other->examinations()->create(['examined_on' => today(), 'examiner' => 'Sentinel', 'result' => 'repairs', 'repairs_by' => today()->addMonth(), 'findings' => 'x']);

        $this->actingAs(User::factory()->create());
        $this->get(route('pressure.show', $system))->assertOk()->assertDontSee('Record an examination');
        $this->post(route('pressure.examinations.store', $system), ['examined_on' => today()->toDateString(), 'examiner' => 'x', 'result' => 'safe'])->assertForbidden();

        // A repair belongs to its own system.
        $this->actingAs(User::factory()->withPermissions('pressure.view', 'pressure.edit')->create())
            ->post(route('pressure.repaired', [$system, $exam]), ['repairs_done_on' => today()->toDateString()])->assertNotFound();
    }
}
