<?php

namespace Tests\Feature;

use App\Models\Equipment;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EquipmentCalibrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_calibrations_set_the_next_due_date_and_flag_equipment(): void
    {
        Storage::fake('files');
        $this->travelTo('2026-12-09 09:00:00');
        $editor = User::factory()->withPermissions('equipment.view', 'equipment.edit')->create();
        $meter = Equipment::factory()->create(['name' => 'Torque wrench', 'asset_tag' => 'TW-01', 'status' => 'in_use', 'calibration_every_months' => 12]);
        $drill = Equipment::factory()->create(['name' => 'Drill', 'asset_tag' => 'DR-01', 'status' => 'in_use']);

        $this->assertTrue($meter->isCalibrationOverdue());
        $this->actingAs($editor)->get(route('equipment.index', ['tab' => 'calibration']))->assertSee('TW-01')->assertDontSee('DR-01')->assertSee('Calibration overdue');

        $this->post(route('equipment.calibrations.store', $meter), [
            'calibrated_on' => '2026-01-01', 'every_months' => 12, 'result' => 'passed', 'certificate_number' => 'MC-4471',
            'certificate' => UploadedFile::fake()->createWithContent('cert.pdf', "%PDF-1.4\n%cert"),
        ])->assertSessionHas('status', 'Calibrated TW-01 Torque wrench. Next due 1 Jan 2027.');
        $this->assertSame('calibration', StoredFile::sole()->attachable_type);
        $meter->refresh();
        $this->assertTrue($meter->isCalibrationDueSoon());
        $this->get(route('equipment.index'))->assertSee('Calibrate by 1 Jan');
        $this->get(route('equipment.show', $meter))->assertSee('MC-4471')->assertSee('cert.pdf')->assertSee('Next due 1 Jan 2027');

        $this->post(route('equipment.calibrations.store', $meter), ['calibrated_on' => '2026-12-09', 'every_months' => 6, 'result' => 'failed', 'note' => 'Reads 8% high'])
            ->assertSessionHas('status', 'TW-01 Torque wrench failed calibration and is now marked in repair. Calibrate it again once it is fixed.');
        $meter->refresh();
        $this->assertSame('in_repair', $meter->status);
        $this->assertSame(6, $meter->calibration_every_months);
        $this->assertTrue($meter->isCalibrationOverdue());

        $this->post(route('equipment.calibrations.store', $meter), ['calibrated_on' => '2026-12-10', 'every_months' => 6, 'result' => 'passed'])
            ->assertSessionHasErrorsIn('calibration', ['calibrated_on' => 'Record calibrations once they have been done.']);
    }

    public function test_only_editors_record_calibrations(): void
    {
        $meter = Equipment::factory()->create(['calibration_every_months' => 12]);
        $this->actingAs(User::factory()->withPermissions('equipment.view')->create())
            ->post(route('equipment.calibrations.store', $meter), ['calibrated_on' => today()->toDateString(), 'every_months' => 12, 'result' => 'passed'])
            ->assertForbidden();
    }
}
