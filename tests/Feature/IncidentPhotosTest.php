<?php

namespace Tests\Feature;

use App\Models\Incident;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class IncidentPhotosTest extends TestCase
{
    use RefreshDatabase;

    private User $reporter;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('files');
        $this->travelTo('2026-12-04 10:00:00');
        $this->reporter = User::factory()->create(['name' => 'Tom Achebe']);
    }

    private function report(array $photos): Incident
    {
        $this->actingAs($this->reporter)->post(route('incidents.store'), [
            'title' => 'Pallet fell in aisle 4', 'type' => 'near_miss', 'severity' => 'medium',
            'occurred_at' => '2026-12-04T08:30', 'description' => 'Nobody hurt.', 'photos' => $photos,
        ])->assertSessionHasNoErrors();

        return Incident::sole();
    }

    public function test_photos_sent_with_a_report_show_on_the_incident_for_whoever_can_see_it(): void
    {
        $this->actingAs($this->reporter)->get(route('incidents.create'))->assertSee('data-photo-markup', false);
        $incident = $this->report([UploadedFile::fake()->image('rack.jpg', 640, 480)]);

        $photo = StoredFile::where('attachable_type', 'incident')->sole();
        $this->assertSame((string) $incident->id, $photo->attachable_id);
        $this->get(route('incidents.show', $incident))->assertOk()
            ->assertSee('Photos and files')->assertSee(route('files.raw', $photo))->assertSee('rack.jpg');
        $this->get(route('files.raw', $photo))->assertOk();

        // The reporter can add more afterwards; someone who can't see the incident can't see or add photos.
        $this->post(route('attachments.store', ['incident', $incident->id]), ['files' => [UploadedFile::fake()->image('later.png')]])
            ->assertSessionHasNoErrors();
        $this->assertSame(2, StoredFile::where('attachable_type', 'incident')->count());

        $stranger = User::factory()->create();
        $this->actingAs($stranger)->get(route('files.raw', $photo))->assertNotFound();
        $this->post(route('attachments.store', ['incident', $incident->id]), ['files' => [UploadedFile::fake()->image('x.png')]])->assertNotFound();

        $investigator = User::factory()->withPermissions('incidents.view', 'incidents.view_all', 'incidents.edit')->create();
        $this->actingAs($investigator)->get(route('incidents.show', $incident))->assertSee(route('files.raw', $photo));
    }

    public function test_only_pictures_are_taken_as_photos(): void
    {
        $this->actingAs($this->reporter)->post(route('incidents.store'), [
            'title' => 'Spill', 'type' => 'near_miss', 'severity' => 'low',
            'occurred_at' => '2026-12-04T08:30', 'description' => 'Oil by dock 2.', 'photos' => [UploadedFile::fake()->createWithContent('notes.txt', 'hello')],
        ])->assertSessionHasErrors('photos.0');

        $this->assertSame(0, Incident::count());
    }
}
