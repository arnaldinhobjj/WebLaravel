<?php

namespace Tests\Feature;

use App\Mail\FortValeEmail;
use App\Models\Department;
use App\Models\Equipment;
use App\Models\Tag;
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

    public function test_ticking_update_changes_people_already_here_but_never_their_tags_or_department(): void
    {
        Mail::fake();
        $admin = User::factory()->withPermissions('people.view', 'people.create', 'people.edit')->create(['email' => 'admin@example.com']);
        $finance = Tag::factory()->create(['name' => 'Finance']);
        $operations = Department::factory()->create(['name' => 'Operations']);
        Department::factory()->create(['name' => 'Warehouse']);
        $sam = User::factory()->create(['name' => 'Sam Okafor', 'email' => 'sam@example.com', 'job_title' => 'Clerk', 'started_on' => '2025-02-03', 'department_id' => $operations->id]);
        $sam->tags()->attach($finance);
        $csv = 'name,email,job_title,department,manager_email,started_on
'
            .'Sam Okafor-Reid,SAM@example.com,Site manager,Warehouse,admin@example.com,
'
            .'New Person,new@example.com,,Warehouse,sam@example.com,
';

        $this->actingAs($admin)->get(route('imports.show', 'people'))->assertSee('Update people already here');
        $this->from(route('imports.show', 'people'))->post(route('imports.store', 'people'), ['file' => $this->csv($csv)])
            ->assertSessionHas('import_problems', [2 => ['Someone already has the email sam@example.com.']]);
        $this->post(route('imports.store', 'people'), ['file' => $this->csv($csv), 'update_existing' => 1, 'check_only' => 1])
            ->assertSessionHas('status', 'All 2 rows are fine: 1 to add and 1 to update. Untick “Only check” to save them.');
        $this->post(route('imports.store', 'people'), ['file' => $this->csv($csv), 'update_existing' => 1, 'invite' => 1])
            ->assertSessionHas('status', 'Added 1 person and updated 1 from the file. Emailed 1 invite.');

        $sam->refresh();
        $this->assertSame(['Sam Okafor-Reid', 'Site manager', '2025-02-03', $operations->id, $admin->id], [$sam->name, $sam->job_title, $sam->started_on->toDateString(), $sam->department_id, $sam->manager_id]);
        $this->assertSame([$finance->id], $sam->tags()->pluck('tags.id')->map(fn ($id): int => (int) $id)->all());
        $this->assertSame('Warehouse', User::where('email', 'new@example.com')->sole()->department->name);
        Mail::assertSent(FortValeEmail::class, 1);

        // Making the admin report to Sam, who reports to the admin, changes nothing.
        $this->from(route('imports.show', 'people'))->post(route('imports.store', 'people'), ['update_existing' => 1, 'file' => $this->csv(
            'name,email,job_title,manager_email
Sam Okafor-Reid,sam@example.com,Director,
Admin,admin@example.com,,sam@example.com
'
        ), 'check_only' => 1])->assertSessionHas('import_problems', [3 => ['sam@example.com already reports to Admin, so can’t be their manager.']])->assertSessionHasInput('update_existing', 1);
        $this->assertSame(['Site manager', null], [$sam->fresh()->job_title, $admin->fresh()->manager_id]);

        // Updating needs the permission to edit people, not just to add them.
        $this->actingAs(User::factory()->withPermissions('people.view', 'people.create')->create());
        $this->get(route('imports.show', 'people'))->assertDontSee('Update people already here');
        $this->post(route('imports.store', 'people'), ['file' => $this->csv($csv), 'update_existing' => 1])->assertForbidden();
    }

    public function test_ticking_update_changes_equipment_already_here_leaving_empty_cells_alone(): void
    {
        $manager = User::factory()->withPermissions('equipment.view', 'equipment.create', 'equipment.edit')->create();
        $drill = Equipment::factory()->create(['asset_tag' => 'DRL-0001', 'name' => 'Old drill', 'category' => 'tools', 'status' => 'in_use', 'serial' => 'SN1']);

        $this->actingAs($manager)->post(route('imports.store', 'equipment'), ['update_existing' => 1, 'file' => $this->csv(
            'asset_tag,name,category,status,serial,location
drl-0001,Cordless drill,Tools,,,Tool store
DRL-0002,Saw,Tools,,,
'
        )])->assertRedirect(route('equipment.index'))->assertSessionHas('status', 'Added 1 piece of equipment and updated 1 from the file.');

        $drill->refresh();
        $this->assertSame(['Cordless drill', 'in_use', 'SN1', 'Tool store'], [$drill->name, $drill->status, $drill->serial, $drill->location]);
        $this->assertSame('in_store', Equipment::where('asset_tag', 'DRL-0002')->sole()->status);
    }

    public function test_managers_can_swap_places_in_one_file_whatever_the_row_order(): void
    {
        $admin = User::factory()->withPermissions('people.view', 'people.create', 'people.edit')->create(['email' => 'admin@example.com']);
        $ana = User::factory()->create(['email' => 'ana@example.com']);
        $ben = User::factory()->create(['email' => 'ben@example.com', 'manager_id' => $ana->id]);

        $this->actingAs($admin)->post(route('imports.store', 'people'), ['update_existing' => 1, 'file' => $this->csv(
            "name,email,manager_email\nAna,ana@example.com,ben@example.com\nBen,ben@example.com,admin@example.com\n"
        )])->assertSessionHas('status', 'Updated 2 people from the file.');
        $this->assertSame([$ben->id, $admin->id], [$ana->fresh()->manager_id, $ben->fresh()->manager_id]);
    }

    public function test_equipment_that_was_disposed_of_stays_retired(): void
    {
        $manager = User::factory()->withPermissions('equipment.view', 'equipment.create', 'equipment.edit')->create();
        $van = Equipment::factory()->create(['asset_tag' => 'VAN-1', 'status' => 'retired', 'disposed_on' => '2026-01-05']);

        $this->actingAs($manager)->post(route('imports.store', 'equipment'), ['update_existing' => 1, 'file' => $this->csv("asset_tag,name,category,status\nVAN-1,Van,Vehicles,In use\n")])
            ->assertSessionHas('import_problems', [2 => ['VAN-1 has been disposed of, so its status has to stay Retired.']]);
        $van->update(['purchase_cost_cents' => 10000, 'residual_cents' => 5000]);
        $this->post(route('imports.store', 'equipment'), ['update_existing' => 1, 'file' => $this->csv("asset_tag,name,category,purchased_on,warranty_ends_on,purchase_cost\nVAN-1,Van,Vehicles,2026-02-01,2026-01-01,10.00\n")])
            ->assertSessionHas('import_problems', [2 => [
                'The warranty would end (2026-01-01) before it was bought (2026-02-01).',
                'It was disposed of on 2026-01-05, before that purchase date.',
                'The cost can’t be less than its residual value.',
            ]]);
        $this->assertSame(['retired', 10000], [$van->fresh()->status, $van->fresh()->purchase_cost_cents]);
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
