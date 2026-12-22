<?php

namespace App\Http\Controllers;

use App\Models\Building;
use App\Models\Incident;
use App\Models\IncidentReportPoint;
use App\Models\User;
use App\Notifications\DueDateReminder;
use App\Services\Files\FileStore;
use App\Support\AnonymousPhoto;
use App\Support\QrCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

/**
 * QR posters for anonymous near-miss reports: investigators put them up
 * round the site; anyone who scans one reports what they saw, no sign-in.
 */
class IncidentReportPointController extends Controller
{
    /** The largest photo a poster report takes, in KB. */
    public const PHOTO_MAX_KB = 10240;

    public function index(): View
    {
        return view('incidents.posters', [
            'points' => IncidentReportPoint::with('building')->orderBy('name')->get(),
            'buildings' => Building::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'building_id' => ['nullable', 'integer', Rule::exists(Building::class, 'id')],
        ], [], ['name' => 'where it goes']);
        $point = IncidentReportPoint::createPoster(trim($data['name']), $data['building_id'] ?? null);

        return redirect()->route('incidents.posters.show', $point)->with('status', 'Poster made. Print it and put it up.');
    }

    /**
     * The printable poster.
     */
    public function show(IncidentReportPoint $point): View
    {
        return view('incidents.poster', ['point' => $point, 'qr' => QrCode::svg($point->link(), 320)]);
    }

    public function destroy(IncidentReportPoint $point): RedirectResponse
    {
        $point->delete();

        return redirect()->route('incidents.posters')->with('status', "The poster at {$point->name} no longer works. Take it down.");
    }

    /**
     * The public form a poster opens.
     */
    public function form(string $token): View
    {
        $point = IncidentReportPoint::findByToken($token);
        abort_if($point === null, 404);

        return view('incidents.public-report', ['point' => $point, 'token' => $token]);
    }

    public function submit(Request $request, string $token): RedirectResponse
    {
        $point = IncidentReportPoint::findByToken($token);
        abort_if($point === null, 404);
        // A hidden field people leave empty; bots fill it in.
        if (filled($request->input('website'))) {
            return redirect()->route('report.show', $token)->with('status', 'Thank you. Your report has been sent.');
        }

        $data = $request->validate([
            'type' => ['required', Rule::in(IncidentReportPoint::TYPES)],
            'title' => ['required', 'string', 'max:160'],
            'description' => ['required', 'string', 'max:5000'],
            'where' => ['nullable', 'string', 'max:120'],
            'occurred_at' => ['required', 'date', 'before_or_equal:now', 'after:'.now()->subMonths(3)->toDateString()],
            'photo' => ['nullable', 'file', 'max:'.self::PHOTO_MAX_KB],
        ], [
            'photo.max' => 'The photo is too large. Send one under '.(self::PHOTO_MAX_KB / 1024).' MB.',
            'photo.uploaded' => 'The photo couldn’t be uploaded; it may be too large.',
        ], ['title' => 'what happened', 'description' => 'details']);
        $photo = $request->hasFile('photo') ? $this->cleanedPhoto($request->file('photo')) : null;

        $photoLost = false;
        try {
            $incident = Incident::create([
                'title' => $data['title'], 'type' => $data['type'], 'severity' => 'low', 'status' => 'open',
                'location' => trim($point->name.(filled($data['where'] ?? null) ? ' · '.$data['where'] : '')),
                'building_id' => $point->building_id, 'occurred_at' => $data['occurred_at'], 'description' => $data['description'],
            ]);
            $incident->notes()->create(['change' => "reported this anonymously from the QR poster at {$point->name}"]);
            if ($photo !== null) {
                $photoLost = ! $this->attachPhoto($incident, $photo);
            }
        } finally {
            if ($photo !== null) {
                @unlink($photo->getPathname());
            }
        }

        $investigators = User::active()->get()->filter(fn (User $person): bool => $person->hasPermission('incidents.edit') && $person->hasPermission('incidents.view_all'));
        Notification::send($investigators, new DueDateReminder(
            "Anonymous report: {$incident->title}",
            Incident::TYPES[$incident->type]." at {$point->name}. Set its severity and investigate.",
            route('incidents.show', $incident, false),
        ));

        return redirect()->route('report.show', $token)->with('status', $photoLost
            ? 'Thank you. Your report has been sent to the safety team, but the photo couldn’t be saved.'
            : 'Thank you. Your report has been sent to the safety team.');
    }

    /**
     * Attaches the photo to a report already saved. When it can't be stored
     * the report still counts: a note says a photo was lost. The failure is
     * logged by hand because report() would add who is signed in.
     */
    private function attachPhoto(Incident $incident, UploadedFile $photo): bool
    {
        try {
            app(FileStore::class)->attach(null, 'incident', (string) $incident->id, $photo);

            return true;
        } catch (Throwable $exception) {
            Log::error('A photo from a QR poster report could not be stored.', ['incident' => $incident->id, 'error' => $exception::class.': '.$exception->getMessage()]);
            $incident->notes()->create(['change' => 'sent a photo with this report, but it couldn’t be stored']);

            return false;
        }
    }

    /**
     * The reporter's photo rebuilt without its metadata (where and when it
     * was taken, the phone, the file's name), ready to attach. The upload
     * itself is never stored.
     */
    private function cleanedPhoto(UploadedFile $upload): UploadedFile
    {
        $cleaned = AnonymousPhoto::clean((string) file_get_contents($upload->getRealPath()));
        if ($cleaned === null) {
            throw ValidationException::withMessages(['photo' => 'That photo couldn’t be read. Send a JPEG or PNG photo, or leave it out.']);
        }

        $path = (string) tempnam(sys_get_temp_dir(), 'report-photo');
        file_put_contents($path, $cleaned['bytes']);
        $photo = new UploadedFile($path, 'Photo from QR poster.'.$cleaned['extension'], $cleaned['mime'], null, true);
        try {
            app(FileStore::class)->assertAcceptableFor($photo, 'photo');
        } catch (ValidationException $exception) {
            @unlink($path);

            throw $exception;
        }

        return $photo;
    }
}
