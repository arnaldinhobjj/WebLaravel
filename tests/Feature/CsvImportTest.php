<?php

namespace Tests\Feature;

use App\Mail\FortValeEmail;
use App\Models\Department;
use App\Models\Equipment;
use App\Models\TrainingCourse;
use App\Models\TrainingRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class CsvImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_people_are_checked_then_added_with_their_managers_and_invited(): void
    {
        Mail::fake();
        $admin = User::factory()->withPermissions('people.view', 'people.create', 'people.edit')->create();
        Department::factory()->create(['name' => 'Operations']);
        $csv = "\u{FEFF}Name,Email,Job title,Department,Manager email,Started on\n"
            ."Sam Okafor,Sam.Okafor@example.com,Site manager,operations,,2026-01-05\n\n"
            ."Lee Ward,lee.ward@example.com,,,sam.okafor@example.com,\n";

        $this->actingAs($admin)->get(route('tags.index'))->assertSee(route('imports.show', 'people'));
        $this->get(route('imports.show', 'people'))->assertOk()->assertSee('manager_email');
        $this->post(route('imports.store', 'people'), ['file' => $this->csv($csv), 'check_only' => 1])
            ->assertSessionHas('status', 'All 2 rows are fine. Untick “Only check” to add them.');
        $this->assertSame(1, User::count());

        $this->post(route('imports.store', 'people'), ['file' => $this->csv($csv), 'invite' => 1])
            ->assertRedirect(route('tags.index'))->assertSessionHas('status', 'Added 2 people from the file. Emailed 2 invites.');
        $sam = User::where('email', 'sam.okafor@example.com')->sole();
        $this->assertSame(['Site manager', 'Operations', '2026-01-05'], [$sam->job_title, $sam->department->name, $sam->started_on->toDateString()]);
        $this->assertSame($sam->id, User::where('email', 'lee.ward@example.com')->sole()->manager_id);
        Mail::assertSent(FortValeEmail::class, 2);
    }

    public function test_a_file_with_any_bad_row_adds_nothing_and_says_which_lines_to_fix(): void
    {
        $admin = User::factory()->withPermissions('people.view', 'people.create')->create(['email' => 'admin@example.com']);
        $csv = "name,email,department\nAna Silva,ana@example.com,\nBen Hall,admin@example.com,Nowhere\nAna Again,ANA@example.com,\n";

        $this->actingAs($admin)->from(route('imports.show', 'people'))->post(route('imports.store', 'people'), ['file' => $this->csv($csv)])
            ->assertRedirect(route('imports.show', 'people'))
            ->assertSessionHasErrors(['file' => 'Nothing was added: 2 rows need fixing. Fix them and upload the file again.'])
            ->assertSessionHas('import_problems', [
                3 => ['Someone already has the email admin@example.com.', 'There’s no department called Nowhere.'],
                4 => ['ana@example.com is in the file twice.'],
            ]);
        $this->assertSame(1, User::count());

        $this->post(route('imports.store', 'people'), ['file' => $this->csv("name,job_title\nAna,Clerk\n")])
            ->assertSessionHasErrors(['file' => 'The first line must name the columns. Missing: email.']);
    }

    public function test_equipment_and_training_records_are_imported(): void
    {
        $this->travelTo('2026-12-10 09:00');
        $manager = User::factory()->withPermissions('equipment.view', 'equipment.create', 'training.view', 'training.create')->create(['email' => 'jo@example.com']);
        Equipment::factory()->create(['asset_tag' => 'DRL-0001']);
        $csv = "asset_tag,name,category,status,purchase_cost\ndrl-0042,Cordless drill,Plant and machinery,,1,249.50\nDRL-0001,Old drill,Tools,In use,\n";

        $this->actingAs($manager)->post(route('imports.store', 'equipment'), ['file' => $this->csv($csv)])
            ->assertSessionHas('import_problems', [3 => ['Another piece of equipment has the asset tag DRL-0001.']]);
        $this->post(route('imports.store', 'equipment'), ['file' => $this->csv("asset_tag,name,category,status,purchase_cost\ndrl-0042,Cordless drill,Plant and machinery,,\"1,249.50\"\n")])
            ->assertRedirect(route('equipment.index'))->assertSessionHas('status', 'Added 1 piece of equipment from the file.');
        $drill = Equipment::where('asset_tag', 'DRL-0042')->sole();
        $this->assertSame(['plant', 'in_store', 124950], [$drill->category, $drill->status, $drill->purchase_cost_cents]);

        TrainingCourse::factory()->create(['name' => 'Fire marshal', 'valid_for_months' => 36]);
        $this->post(route('imports.store', 'training'), ['file' => $this->csv("email,course,completed_on\nJO@example.com,fire marshal,2026-06-15\nnobody@example.com,First aid,2027-01-01\n")])
            ->assertSessionHas('import_problems', [3 => ['The completed on field must be a date before or equal to today.', 'There’s nobody with the email nobody@example.com.', 'There’s no course called First aid.']]);
        $this->post(route('imports.store', 'training'), ['file' => $this->csv("email,course,completed_on\nJO@example.com,fire marshal,2026-06-15\n")])
            ->assertRedirect(route('training.index'))->assertSessionHas('status', 'Added 1 training record from the file.');
        $record = TrainingRecord::sole();
        $this->assertSame([$manager->id, '2029-06-15', $manager->id], [$record->user_id, $record->expires_on->toDateString(), $record->recorded_by_id]);
    }

    public function test_people_can_only_import_what_they_may_add(): void
    {
        $this->actingAs(User::factory()->withPermissions('equipment.view')->create());

        $this->get(route('imports.show', 'equipment'))->assertForbidden();
        $this->post(route('imports.store', 'people'), ['file' => $this->csv("name,email\nA,a@example.com\n")])->assertForbidden();
        $this->get('/imports/suppliers')->assertNotFound();
    }

    private function csv(string $content): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('import.csv', $content);
    }
}
