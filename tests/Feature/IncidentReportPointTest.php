<?php

namespace Tests\Feature;

use App\Models\Building;
use App\Models\Incident;
use App\Models\IncidentReportPoint;
use App\Models\StoredFile;
use App\Models\User;
use App\Notifications\DueDateReminder;
use App\Services\Files\FileStore;
use App\Support\AnonymousPhoto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

class IncidentReportPointTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_manager_puts_up_a_poster_and_anyone_reports_a_near_miss_anonymously(): void
    {
        Notification::fake();
        $investigator = User::factory()->withPermissions('incidents.view', 'incidents.view_all', 'incidents.edit')->create();
        $bystander = User::factory()->withPermissions('incidents.view')->create();
        $building = Building::factory()->create();

        $this->actingAs($investigator)->post(route('incidents.posters.store'), ['name' => ' Loading bay ', 'building_id' => $building->id])
            ->assertSessionHas('status', 'Poster made. Print it and put it up.');
        $point = IncidentReportPoint::sole();
        $this->assertSame('Loading bay', $point->name);
        $this->assertNotSame($point->token, $point->getRawOriginal('token'));
        $this->get(route('incidents.posters.show', $point))->assertOk()->assertSee($point->link(), false);
        $link = $point->link();

        auth()->logout();
        $this->get($link)->assertOk()->assertSee('At Loading bay');
        $this->post(route('report.submit', $point->token), [
            'type' => 'near_miss', 'title' => 'Pallet nearly fell', 'description' => 'Top rack wobbles',
            'where' => 'Aisle 4', 'occurred_at' => now()->subHour()->format('Y-m-d\TH:i'),
        ])->assertRedirect(route('report.show', $point->token))->assertSessionHas('status', 'Thank you. Your report has been sent to the safety team.');

        $incident = Incident::sole();
        $this->assertSame(['Pallet nearly fell', 'near_miss', 'low', 'open', 'Loading bay · Aisle 4', $building->id, null], [
            $incident->title, $incident->type, $incident->severity, $incident->status, $incident->location, $incident->building_id, $incident->reported_by_id,
        ]);
        $this->assertSame('reported this anonymously from the QR poster at Loading bay', $incident->notes()->sole()->change);
        Notification::assertSentTo($investigator, DueDateReminder::class);
        Notification::assertNotSentTo($bystander, DueDateReminder::class);
    }

    public function test_bots_unknown_links_and_removed_posters_get_nowhere(): void
    {
        $point = IncidentReportPoint::createPoster('Canteen', null);
        $token = $point->token;

        $this->post(route('report.submit', $token), [
            'type' => 'fire', 'title' => 'Spam', 'description' => 'Spam', 'occurred_at' => now()->format('Y-m-d\TH:i'), 'website' => 'https://spam.example',
        ])->assertRedirect(route('report.show', $token));
        $this->assertSame(0, Incident::count());

        $this->post(route('report.submit', $token), ['type' => 'injury', 'title' => 'x', 'description' => 'x', 'occurred_at' => now()->subYear()->toDateString()])
            ->assertSessionHasErrors(['type', 'occurred_at']);

        $this->get(route('report.show', str_repeat('a', 32)))->assertNotFound();

        $manager = User::factory()->withPermissions('incidents.view', 'incidents.view_all', 'incidents.edit')->create();
        $this->actingAs($manager)->delete(route('incidents.posters.destroy', $point))->assertRedirect(route('incidents.posters'));
        auth()->logout();
        $this->get(route('report.show', $token))->assertNotFound();
    }

    public function test_only_people_who_handle_incidents_manage_posters(): void
    {
        $point = IncidentReportPoint::createPoster('Canteen', null);
        $this->actingAs(User::factory()->withPermissions('incidents.view')->create());

        $this->get(route('incidents.posters'))->assertForbidden();
        $this->post(route('incidents.posters.store'), ['name' => 'Yard'])->assertForbidden();
        $this->get(route('incidents.posters.show', $point))->assertForbidden();
        $this->delete(route('incidents.posters.destroy', $point))->assertForbidden();
    }

    public function test_a_photo_sent_from_a_poster_is_kept_without_anything_that_could_identify_the_reporter(): void
    {
        Notification::fake();
        Storage::fake('files');
        $point = IncidentReportPoint::createPoster('Loading bay', null);

        // A phone photo: EXIF with GPS and the orientation, XMP, a comment, and a maker trailer after the image.
        $jpeg = UploadedFile::fake()->image('x.jpg', 40, 30)->getContent();
        $tiff = "MM\x00\x2A".pack('N', 8).pack('n', 2).pack('nnN', 0x0112, 3, 1).pack('nn', 6, 0)
            .pack('nnNN', 0x8825, 4, 1, 38).pack('N', 0).'GPS 51.5072N 0.1276W Pixel 9 Pro Jo Bloggs';
        $exif = "Exif\0\0".$tiff;
        $xmp = "http://ns.adobe.com/xap/1.0/\0<x:xmpmeta>CreateDate 2026-12-04 Jo Bloggs</x:xmpmeta>";
        $comment = 'Jo Bloggs phone';
        $photo = "\xFF\xD8\xFF\xE1".pack('n', strlen($exif) + 2).$exif
            ."\xFF\xE1".pack('n', strlen($xmp) + 2).$xmp
            ."\xFF\xFE".pack('n', strlen($comment) + 2).$comment
            .substr($jpeg, 2).'SEFT Jo Bloggs';

        $this->post(route('report.submit', $point->token), [
            'type' => 'near_miss', 'title' => 'Pallet nearly fell', 'description' => 'Top rack wobbles',
            'occurred_at' => now()->subHour()->format('Y-m-d\TH:i'),
            'photo' => UploadedFile::fake()->createWithContent('IMG_Jo_Bloggs_0042.jpg', $photo),
        ])->assertSessionHasNoErrors()->assertSessionHas('status', 'Thank you. Your report has been sent to the safety team.');

        $incident = Incident::sole();
        $this->assertSame(['low', null], [$incident->severity, $incident->reported_by_id]);
        $file = StoredFile::where('attachable_type', 'incident')->sole();
        $this->assertSame([(string) $incident->id, 'Photo from QR poster.jpg', null, null, 'image/jpeg'], [
            $file->attachable_id, $file->name, $file->created_by, $file->currentVersion->uploaded_by, $file->mime,
        ]);

        $stored = Storage::disk('files')->get($file->currentVersion->path);
        $this->assertStringNotContainsString('Jo Bloggs', $stored);
        $this->assertStringNotContainsString('51.5072', $stored);
        $this->assertStringNotContainsString('xmpmeta', $stored);
        $this->assertStringEndsWith("\xFF\xD9", $stored);
        $this->assertSame([40, 30], array_slice(getimagesizefromstring($stored), 0, 2));
        // Only which way up it goes is kept, so it still shows upright.
        $this->assertStringContainsString("Exif\0\0MM\x00\x2A".pack('N', 8).pack('n', 1).pack('nnN', 0x0112, 3, 1).pack('nn', 6, 0).pack('N', 0), $stored);
    }

    public function test_a_png_photo_loses_its_text_chunks(): void
    {
        Notification::fake();
        Storage::fake('files');
        $point = IncidentReportPoint::createPoster('Canteen', null);

        $png = UploadedFile::fake()->image('x.png', 20, 20)->getContent();
        $text = 'Author'."\0".'Jo Bloggs';
        $chunk = pack('N', strlen($text)).'tEXt'.$text.pack('N', crc32('tEXt'.$text));
        $photo = substr($png, 0, 33).$chunk.substr($png, 33);

        $this->post(route('report.submit', $point->token), [
            'type' => 'other', 'title' => 'Wet floor', 'description' => 'No sign out',
            'occurred_at' => now()->subHour()->format('Y-m-d\TH:i'),
            'photo' => UploadedFile::fake()->createWithContent('photo.png', $photo),
        ])->assertSessionHasNoErrors();

        $file = StoredFile::where('attachable_type', 'incident')->sole();
        $stored = Storage::disk('files')->get($file->currentVersion->path);
        $this->assertSame('Photo from QR poster.png', $file->name);
        $this->assertStringNotContainsString('Jo Bloggs', $stored);
        $this->assertSame([20, 20], array_slice(getimagesizefromstring($stored), 0, 2));
    }

    public function test_anything_that_isnt_a_readable_photo_is_turned_away_and_nothing_is_saved(): void
    {
        Notification::fake();
        Storage::fake('files');
        $point = IncidentReportPoint::createPoster('Canteen', null);
        $report = fn (UploadedFile $photo) => $this->post(route('report.submit', $point->token), [
            'type' => 'other', 'title' => 'Wet floor', 'description' => 'No sign out',
            'occurred_at' => now()->subHour()->format('Y-m-d\TH:i'), 'photo' => $photo,
        ]);

        $jpeg = UploadedFile::fake()->image('x.jpg', 40, 30)->getContent();
        $report(UploadedFile::fake()->createWithContent('photo.jpg', '<?php echo "hi";'))->assertSessionHasErrors('photo');
        $report(UploadedFile::fake()->createWithContent('photo.jpg', substr($jpeg, 0, (int) (strlen($jpeg) / 2))))->assertSessionHasErrors('photo');
        $report(UploadedFile::fake()->image('photo.gif', 10, 10))->assertSessionHasErrors('photo');
        $report(UploadedFile::fake()->create('photo.jpg', 11 * 1024, 'image/jpeg'))->assertSessionHasErrors('photo');

        $this->assertSame([0, 0], [Incident::count(), StoredFile::count()]);
        $this->get(route('report.show', $point->token))->assertSee('enctype="multipart/form-data"', false)->assertSee('name="photo"', false);
    }

    public function test_blocks_that_arent_part_of_the_image_are_dropped(): void
    {
        $jpeg = UploadedFile::fake()->image('x.jpg', 40, 30)->getContent();
        $block = fn (int $marker, string $data): string => "\xFF".chr($marker).pack('n', strlen($data) + 2).$data;
        $adobe = "Adobe\x00\x64\x00\x00\x00\x00\x01";

        $cleaned = AnonymousPhoto::clean("\xFF\xD8".$block(0xEE, $adobe.'Jo Bloggs').$block(0xEE, 'Jo Bloggs').$block(0xF0, 'Jo Bloggs').$block(0xDC, 'Jo Bloggs').substr($jpeg, 2));
        $this->assertStringNotContainsString('Jo Bloggs', $cleaned['bytes']);
        $this->assertSame(1, substr_count($cleaned['bytes'], $block(0xEE, $adobe)));
        $this->assertNotFalse(@imagecreatefromstring($cleaned['bytes']));

        $png = UploadedFile::fake()->image('x.png', 20, 20)->getContent();
        $this->assertNotNull(AnonymousPhoto::clean($png));
        $ending = 'Jo Bloggs';
        $this->assertNull(AnonymousPhoto::clean(substr($png, 0, -12).pack('N', strlen($ending)).'IEND'.$ending.pack('N', crc32('IEND'.$ending))));
    }

    public function test_a_report_still_reaches_investigators_when_its_photo_cant_be_stored(): void
    {
        Notification::fake();
        $investigator = User::factory()->withPermissions('incidents.view_all', 'incidents.edit')->create();
        $point = IncidentReportPoint::createPoster('Canteen', null);
        $this->partialMock(FileStore::class, fn (MockInterface $mock) => $mock->shouldReceive('attach')->once()->andThrow(new RuntimeException('Storage is down')));

        $this->post(route('report.submit', $point->token), [
            'type' => 'other', 'title' => 'Wet floor', 'description' => 'No sign out',
            'occurred_at' => now()->subHour()->format('Y-m-d\TH:i'), 'photo' => UploadedFile::fake()->image('photo.jpg', 40, 30),
        ])->assertSessionHasNoErrors()->assertSessionHas('status', 'Thank you. Your report has been sent to the safety team, but the photo couldn’t be saved.');

        $this->assertTrue(Incident::sole()->notes()->where('change', 'sent a photo with this report, but it couldn’t be stored')->exists());
        Notification::assertSentTo($investigator, DueDateReminder::class);
    }
}
