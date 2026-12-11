<?php

namespace Tests\Feature;

use App\Models\LiftingEquipment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LiftingEquipmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_equipment_is_registered_and_examined(): void
    {
        $this->travelTo('2026-12-09 10:00:00');
        $facilities = User::factory()->withPermissions('lifting.view', 'lifting.edit')->create();
        $this->actingAs($facilities);

        $sling = ['reference' => 'le-07', 'name' => 'Chain sling, 2 leg', 'kind' => 'accessory', 'swl_kg' => 2000, 'exam_months' => 12];
        $this->post(route('lifting.store'), $sling)
            ->assertSessionHasErrors(['exam_months' => 'Equipment that lifts people, and lifting accessories, must be examined every 6 months.'], errorBag: 'item');
        $this->post(route('lifting.store'), ['kind' => 'platform', 'lifts_people' => '1'] + $sling)->assertSessionHasErrors('exam_months', errorBag: 'item');

        $this->post(route('lifting.store'), ['exam_months' => 6] + $sling)
            ->assertSessionHas('status', 'Added LE-07. Record its thorough examination before it is used.');
        $item = LiftingEquipment::sole();
        $this->assertSame('never', $item->status());
        $this->get(route('lifting.show', $item))->assertSee('2 t')->assertSee('Not examined yet')->assertSee('Don’t use this');

        $this->post(route('lifting.examinations.store', $item), ['examined_on' => '2026-12-01', 'examiner' => 'Allied Inspections', 'result' => 'defects'])
            ->assertSessionHasErrors(['defects' => 'List the defects the examiner found.', 'fix_by' => 'Say when the defects must be fixed by.'], errorBag: 'examination');
        $this->post(route('lifting.examinations.store', $item), ['examined_on' => '2026-12-01', 'examiner' => 'Allied Inspections', 'result' => 'defects', 'defects' => 'Worn hook latch', 'fix_by' => '2026-12-20'])
            ->assertSessionHas('status', 'Examination saved. Fix the defects by 20 Dec 2026.');
        $this->assertSame('defects', $item->refresh()->status());
        $this->assertTrue($item->isSafeToUse());

        $this->post(route('lifting.examinations.store', $item), ['examined_on' => '2026-12-08', 'examiner' => 'Allied Inspections', 'result' => 'pass', 'defects' => 'ignored', 'fix_by' => '2026-12-30'])
            ->assertSessionHas('status', 'Examination saved. Next one due 8 Jun 2027.');
        $this->assertNull($item->refresh()->lastExamination->defects);

        // A backdated report with defects confirms its own fix-by date, not the newer pass's.
        $this->post(route('lifting.examinations.store', $item), ['examined_on' => '2026-12-05', 'examiner' => 'Allied Inspections', 'result' => 'defects', 'defects' => 'Frayed tag', 'fix_by' => '2026-12-22'])
            ->assertSessionHas('status', 'Examination saved. Fix the defects by 22 Dec 2026.');

        $this->post(route('lifting.examinations.store', $item), ['examined_on' => '2026-12-09', 'examiner' => 'Allied Inspections', 'result' => 'fail', 'defects' => 'Link stretched'])
            ->assertSessionHas('status', 'LE-07 is not safe to use. Take it out of service and label it until it is repaired and re-examined.');
        $this->assertSame('unsafe', $item->refresh()->status());
        $this->post(route('lifting.examinations.store', $item), ['examined_on' => '2026-12-01', 'examiner' => 'Allied Inspections', 'result' => 'fail', 'defects' => 'Hook latch missing'])
            ->assertSessionHas('status', 'Examination saved. The one on 9 Dec 2026 is later, so it still decides whether LE-07 can be used.');

        // Six months on, an in-date pass lapses.
        $this->post(route('lifting.examinations.store', $item), ['examined_on' => '2026-12-09', 'examiner' => 'Allied Inspections', 'result' => 'pass']);
        $this->travelTo('2027-06-10');
        $this->assertSame('overdue', $item->refresh()->status());
        $this->get(route('lifting.index'))->assertOk()->assertSeeInOrder(['LE-07', 'Chain sling', 'Exam overdue since 9 Jun 2027']);

        $this->post(route('lifting.retire', $item))->assertSessionHas('status', 'LE-07 retired.');
        $this->get(route('lifting.index'))->assertSee('Everything is examined and in date.');
        $this->post(route('lifting.examinations.store', $item), ['examined_on' => '2027-06-10', 'examiner' => 'X', 'result' => 'pass'])->assertStatus(422);
    }

    public function test_everyone_can_look_but_only_editors_change(): void
    {
        $item = LiftingEquipment::create(['reference' => 'LE-01', 'name' => 'Counterbalance forklift', 'kind' => 'forklift', 'swl_kg' => 2500, 'exam_months' => 12]);

        $this->actingAs(User::factory()->create())->get(route('lifting.show', $item))->assertOk()->assertSee('2.5 t')->assertDontSee('Record an examination');
        $this->post(route('lifting.examinations.store', $item), ['examined_on' => today()->toDateString(), 'examiner' => 'X', 'result' => 'pass'])->assertForbidden();
    }

    public function test_defects_left_unfixed_past_their_date_stop_the_equipment(): void
    {
        $this->travelTo('2026-12-09 10:00:00');
        $item = LiftingEquipment::create(['reference' => 'LE-03', 'name' => 'Pallet hoist', 'kind' => 'hoist', 'swl_kg' => 500, 'exam_months' => 6]);
        $item->examinations()->create(['examined_on' => '2026-11-01', 'examiner' => 'Allied', 'result' => 'defects', 'defects' => 'Worn brake', 'fix_by' => '2026-12-09']);
        $this->assertSame('defects', $item->status());
        $this->assertTrue($item->isSafeToUse());

        $this->travelTo('2026-12-10 10:00:00');
        $this->assertSame('repair_overdue', $item->refresh()->status());
        $this->assertFalse($item->isSafeToUse());
        $this->actingAs(User::factory()->create())->get(route('lifting.show', $item))->assertOk()
            ->assertSee('Repairs overdue since 9 Dec 2026')
            ->assertSee('Don’t use this: its defects were due to be fixed by 9 Dec 2026. Repair it and have it re-examined.');
    }
}
