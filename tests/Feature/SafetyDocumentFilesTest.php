<?php

namespace Tests\Feature;

use App\Models\Building;
use App\Models\BuildingCertificate;
use App\Models\InsurancePolicy;
use App\Models\LevExamination;
use App\Models\LevSystem;
use App\Models\LiftingEquipment;
use App\Models\PressureSystem;
use App\Models\StoredFile;
use App\Models\Tag;
use App\Models\User;
use App\Support\Attachables;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SafetyDocumentFilesTest extends TestCase
{
    use RefreshDatabase;

    private function pdf(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n%{$name}");
    }

    public function test_a_certificate_keeps_its_file_and_loses_it_when_removed(): void
    {
        Storage::fake('files');
        $this->travelTo('2026-12-10 10:00:00');
        $building = Building::factory()->create(['name' => 'Workshop']);
        $editor = User::factory()->withPermissions('building_certificates.view', 'building_certificates.edit')->create();

        $this->actingAs($editor)->post(route('building-certificates.store'), [
            'building_id' => $building->id, 'kind' => 'gas_safety', 'issued_on' => '2026-12-01', 'outcome' => 'satisfactory', 'file' => $this->pdf('gas-2026.pdf'),
        ])->assertSessionHas('status');
        $certificate = BuildingCertificate::sole();
        $file = StoredFile::sole();
        $this->assertSame(['building_certificate', (string) $certificate->id], [$file->attachable_type, $file->attachable_id]);
        $this->get(route('building-certificates.show', $certificate))->assertOk()->assertSee('Certificate files')->assertSee('gas-2026.pdf');

        $viewer = User::factory()->withPermissions('building_certificates.view')->create();
        $this->actingAs($viewer)->get(route('files.preview', $file))->assertOk();
        $this->post(route('attachments.store', ['building_certificate', $certificate->id]), ['files' => [$this->pdf('more.pdf')]])->assertForbidden();
        Tag::everyone()->update(['permissions' => []]);
        $this->actingAs(User::factory()->create())->get(route('files.preview', $file))->assertNotFound();

        $this->actingAs($editor)->delete(route('building-certificates.destroy', $certificate))->assertRedirect();
        $this->assertSame(0, StoredFile::count());
    }

    public function test_insurance_policies_take_their_documents_from_editors(): void
    {
        Storage::fake('files');
        $policy = InsurancePolicy::create(['kind' => 'cyber', 'insurer' => 'Shield', 'policy_number' => 'SH-1', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'premium_cents' => 90000]);

        $this->actingAs(User::factory()->withPermissions('insurance.view')->create())->get(route('insurance.show', $policy))->assertOk()->assertDontSee('Policy documents');
        $this->post(route('attachments.store', ['insurance_policy', $policy->id]), ['files' => [$this->pdf('schedule.pdf')]])->assertForbidden();

        $editor = User::factory()->withPermissions('insurance.view', 'insurance.edit')->create();
        $this->actingAs($editor)->post(route('attachments.store', ['insurance_policy', $policy->id]), ['files' => [$this->pdf('schedule.pdf')]])
            ->assertSessionHas('status', '1 file attached.');
        $this->get(route('insurance.show', $policy))->assertSee('Policy documents')->assertSee('schedule.pdf');
    }

    public function test_examination_reports_are_added_with_the_examination_or_later(): void
    {
        Storage::fake('files');
        $this->travelTo('2026-12-10 10:00:00');
        $editor = User::factory()->withPermissions('lifting.view', 'lifting.edit', 'lev.view', 'lev.edit', 'pressure.view', 'pressure.edit')->create();
        $hoist = LiftingEquipment::create(['reference' => 'LE-1', 'name' => 'Goods hoist', 'kind' => 'hoist', 'swl_kg' => 500, 'exam_months' => 12]);
        $arms = LevSystem::create(['reference' => 'LEV 1', 'name' => 'Welding arms', 'controls' => 'Welding fume', 'exam_months' => 14]);
        $compressor = PressureSystem::create(['reference' => 'PS 1', 'name' => 'Compressor', 'kind' => 'compressor', 'scheme_ref' => 'W-1', 'scheme_by' => 'Sentinel', 'exam_months' => 26]);

        $this->actingAs($editor)->post(route('lifting.examinations.store', $hoist), ['examined_on' => '2026-12-01', 'examiner' => 'Allianz', 'result' => 'pass', 'report' => $this->pdf('hoist-loler.pdf')])
            ->assertSessionHas('status', 'Examination saved. Next one due 1 Dec 2027.');
        $this->post(route('pressure.examinations.store', $compressor), ['examined_on' => '2026-12-01', 'examiner' => 'Sentinel', 'result' => 'safe', 'report' => $this->pdf('pssr.pdf')])
            ->assertSessionHas('status');
        $this->post(route('lev.examinations.store', $arms), ['examined_on' => '2026-12-01', 'examiner' => 'Airflow Ltd', 'result' => 'pass'])->assertSessionHas('status');
        $this->assertSame(['lifting_examination', 'pressure_examination'], StoredFile::orderBy('id')->pluck('attachable_type')->all());

        $this->get(route('lifting.show', $hoist))->assertOk()->assertSee('hoist-loler.pdf')->assertSee('Add report');
        $this->get(route('pressure.show', $compressor))->assertOk()->assertSee('pssr.pdf');

        // The LEV report arrives a week later.
        $exam = LevExamination::sole();
        $this->post(route('attachments.store', ['lev_examination', $exam->id]), ['files' => [$this->pdf('lev-report.pdf')]])->assertSessionHas('status', '1 file attached.');
        $this->get(route('lev.show', $arms))->assertSee('lev-report.pdf');
        $this->assertSame(route('lev.show', $arms).'#examinations', Attachables::url('lev_examination', (string) $exam->id));

        $viewer = User::factory()->withPermissions('lev.view')->create();
        $this->actingAs($viewer)->get(route('lev.show', $arms))->assertSee('lev-report.pdf')->assertDontSee('Add report')->assertDontSee('Remove “lev-report.pdf”?');
        $this->post(route('attachments.store', ['lev_examination', $exam->id]), ['files' => [$this->pdf('x.pdf')]])->assertForbidden();

        // A wrong report can be taken off again by someone who edits the register.
        $report = StoredFile::where('name', 'lev-report.pdf')->sole();
        $this->delete(route('files.destroy', $report))->assertForbidden();
        $this->actingAs($editor)->get(route('lev.show', $arms))->assertSee('Remove “lev-report.pdf”?');
        $this->delete(route('files.destroy', $report))->assertSessionHas('status', '“lev-report.pdf” moved to the trash.');
        $this->get(route('lev.show', $arms))->assertDontSee(route('files.preview', $report));
    }

    public function test_a_program_is_refused_as_an_examination_report_and_nothing_is_saved(): void
    {
        Storage::fake('files');
        $hoist = LiftingEquipment::create(['reference' => 'LE-1', 'name' => 'Goods hoist', 'kind' => 'hoist', 'swl_kg' => 500, 'exam_months' => 12]);

        $this->actingAs(User::factory()->withPermissions('lifting.view', 'lifting.edit')->create())
            ->post(route('lifting.examinations.store', $hoist), ['examined_on' => today()->toDateString(), 'examiner' => 'Allianz', 'result' => 'pass', 'report' => UploadedFile::fake()->createWithContent('report.pdf', "MZ\x90\x00".str_repeat("\x00", 60)."PE\x00\x00")])
            ->assertSessionHasErrorsIn('examination', ['report' => '“report.pdf” is a program, which isn’t allowed, whatever its name says.']);
        $this->assertSame([0, 0], [$hoist->examinations()->count(), StoredFile::count()]);
    }
}
