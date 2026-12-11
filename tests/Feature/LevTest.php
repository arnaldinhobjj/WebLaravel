<?php

namespace Tests\Feature;

use App\Models\Building;
use App\Models\LevSystem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LevTest extends TestCase
{
    use RefreshDatabase;

    public function test_examinations_decide_whether_a_system_is_in_date_and_working(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $workshop = Building::factory()->create(['name' => 'Workshop']);
        $this->actingAs(User::factory()->withPermissions('lev.view', 'lev.edit')->create());

        $this->post(route('lev.store'), [
            'reference' => 'lev 2', 'name' => 'Woodwork dust extractor', 'controls' => 'Hardwood and MDF dust',
            'building_id' => $workshop->id, 'design_velocity' => '20', 'exam_months' => 14,
        ])->assertSessionHas('status', 'Added LEV 2. Record its last thorough examination.');
        $system = LevSystem::sole();
        $this->assertSame('never', $system->status());

        $this->post(route('lev.examinations.store', $system), ['examined_on' => '2025-11-01', 'examiner' => 'AirSafe', 'result' => 'pass', 'measured_velocity' => '21.4'])
            ->assertSessionHas('status', 'Examination saved. Next one due 1 Jan 2027.');
        $this->assertSame('due', $system->refresh()->status(), 'Fourteen months on is within 30 days.');

        // Below the design velocity can't pass; a fail needs findings.
        $this->post(route('lev.examinations.store', $system), ['examined_on' => '2026-12-09', 'examiner' => 'AirSafe', 'result' => 'pass', 'measured_velocity' => '14.2'])
            ->assertSessionHasErrors(['measured_velocity' => 'That is below its design face velocity of 20.00 m/s, so it can’t pass.'], errorBag: 'examination');
        $this->post(route('lev.examinations.store', $system), ['examined_on' => '2026-12-09', 'examiner' => 'AirSafe', 'result' => 'fail', 'measured_velocity' => '14.2'])
            ->assertSessionHasErrors(['findings' => 'Say what the examiner found wrong.'], errorBag: 'examination');
        $this->post(route('lev.examinations.store', $system), ['examined_on' => '2026-12-09', 'examiner' => 'AirSafe', 'result' => 'fail', 'measured_velocity' => '14.2', 'findings' => 'Split duct to the planer'])
            ->assertSessionHas('status', 'LEV 2 failed. Stop the work it protects until it is repaired and re-tested, or use other controls such as RPE.');
        $this->assertSame('failed', $system->refresh()->status());
        $this->get(route('lev.show', $system))->assertOk()
            ->assertSee('This system failed its last examination: Split duct to the planer.');
        $this->get(route('lev.index'))->assertOk()->assertSee('Failed · not protecting people');

        $this->post(route('lev.examinations.store', $system), ['examined_on' => '2026-12-10', 'examiner' => 'AirSafe', 'result' => 'pass', 'measured_velocity' => '20.5'])
            ->assertSessionHas('status', 'Examination saved. Next one due 10 Feb 2028.');
        $this->assertSame('ok', $system->refresh()->status());

        // A fail recorded late doesn't tell people to stop: the newer pass decides.
        $this->post(route('lev.examinations.store', $system), ['examined_on' => '2026-12-01', 'examiner' => 'AirSafe', 'result' => 'fail', 'measured_velocity' => '12', 'findings' => 'Fan belt slipping'])
            ->assertSessionHas('status', 'Examination saved. The one on 10 Dec 2026 is later, so it still decides whether LEV 2 can be used.');
        $this->assertSame('ok', $system->refresh()->status());
        $this->get(route('lev.index'))->assertOk()->assertSee('Every system is in date and passed its last examination.');
    }

    public function test_everyone_can_see_the_register_but_only_editors_record_examinations(): void
    {
        $system = LevSystem::create(['reference' => 'LEV 1', 'name' => 'Welding arms', 'controls' => 'Welding fume', 'exam_months' => 14]);
        $this->actingAs(User::factory()->create());

        $this->get(route('lev.show', $system))->assertOk()->assertSee('Welding arms')->assertDontSee('Record an examination');
        $this->post(route('lev.examinations.store', $system), ['examined_on' => '2026-12-01', 'examiner' => 'AirSafe', 'result' => 'pass'])->assertForbidden();
        $this->assertSame(0, $system->examinations()->count());
    }
}
