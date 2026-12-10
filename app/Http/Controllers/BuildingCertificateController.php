<?php

namespace App\Http\Controllers;

use App\Models\Building;
use App\Models\BuildingCertificate;
use App\Services\Files\FileStore;
use App\Support\Attachables;
use App\Support\CurrentUser;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Building certificates: the one in force for each building and kind, when
 * it expires, and its history.
 */
class BuildingCertificateController extends Controller
{
    public const TABS = ['attention' => 'Needs attention', 'all' => 'All in force'];

    public function index(Request $request): View
    {
        $tab = $request->query('tab');
        $tab = is_string($tab) && array_key_exists($tab, self::TABS) ? $tab : 'attention';
        $search = mb_strtolower(trim((string) $request->query('q', '')));

        $current = BuildingCertificate::current();
        $certificates = $current
            ->when($search !== '', fn ($list) => $list->filter(fn (BuildingCertificate $certificate): bool => str_contains(mb_strtolower(implode(' ', [
                $certificate->building->name, $certificate->label(), $certificate->reference, $certificate->issued_by,
            ])), $search)))
            ->when($tab === 'attention', fn ($list) => $list->filter(fn (BuildingCertificate $certificate): bool => $certificate->status() !== 'ok'))
            ->sortBy(fn (BuildingCertificate $certificate): string => ($tab === 'attention' ? $certificate->expires_on->format('Ymd') : '').$certificate->building->name.$certificate->label())
            ->values();

        return view('building-certificates.index', [
            'tab' => $tab,
            'search' => $search,
            'certificates' => $certificates,
            'counts' => $current->countBy(fn (BuildingCertificate $certificate): string => $certificate->status()),
            'buildings' => Building::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function show(BuildingCertificate $certificate): View
    {
        $history = BuildingCertificate::with('user')->where('building_id', $certificate->building_id)->where('kind', $certificate->kind)
            ->orderByDesc('issued_on')->orderByDesc('id')->get();

        return view('building-certificates.show', [
            'certificate' => $certificate->load(['building', 'user']),
            'history' => $history,
            'isCurrent' => $history->first()?->is($certificate) ?? false,
            'buildings' => Building::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request, FileStore $files): RedirectResponse
    {
        $data = $request->validateWithBag('certificate', [
            'building_id' => ['required', 'integer', Rule::exists(Building::class, 'id')],
            'kind' => ['required', Rule::in(array_keys(BuildingCertificate::KINDS))],
            'reference' => ['nullable', 'string', 'max:60'],
            'issued_on' => ['required', 'date', 'before_or_equal:today'],
            'expires_on' => ['nullable', 'date', 'after:issued_on'],
            'issued_by' => ['nullable', 'string', 'max:120'],
            'outcome' => ['required', Rule::in(['satisfactory', 'unsatisfactory'])],
            'notes' => ['nullable', 'required_if:outcome,unsatisfactory', 'string', 'max:500'],
            'file' => ['nullable', 'file'],
        ], [
            'building_id.required' => 'Choose the building.',
            'issued_on.before_or_equal' => 'It can’t be issued in the future.',
            'expires_on.after' => 'It must expire after it was issued.',
            'notes.required_if' => 'Say what was found unsatisfactory.',
            'file.uploaded' => 'The file couldn’t be uploaded; it may be larger than the server allows.',
        ]);
        $upload = $request->file('file');
        if ($upload !== null) {
            $files->assertAcceptableFor($upload, 'file', 'certificate');
        }

        $expiresOn = $data['expires_on'] ?? CarbonImmutable::parse($data['issued_on'])->addMonthsNoOverflow(BuildingCertificate::KINDS[$data['kind']]['months'])->toDateString();
        $me = CurrentUser::get();
        $certificate = DB::connection((new BuildingCertificate)->getConnectionName())->transaction(function () use ($data, $expiresOn, $me, $upload, $files): BuildingCertificate {
            $certificate = BuildingCertificate::create([
                'building_id' => $data['building_id'], 'kind' => $data['kind'], 'reference' => $data['reference'] ?? null,
                'issued_on' => $data['issued_on'], 'expires_on' => $expiresOn, 'issued_by' => $data['issued_by'] ?? null,
                'satisfactory' => $data['outcome'] === 'satisfactory', 'notes' => $data['notes'] ?? null, 'user_id' => $me->id,
            ]);
            if ($upload !== null) {
                $files->attach($me, 'building_certificate', (string) $certificate->id, $upload);
            }

            return $certificate;
        });

        return redirect()->route('building-certificates.show', $certificate)->with('status', $certificate->satisfactory
            ? "{$certificate->label()} recorded for {$certificate->building->name}. It expires on {$certificate->expires_on->format('j M Y')}."
            : "{$certificate->label()} recorded as unsatisfactory. Get the work done and record the new certificate.");
    }

    public function destroy(BuildingCertificate $certificate): RedirectResponse
    {
        Attachables::filesFor('building_certificate', $certificate->id)->each->delete();
        $certificate->delete();

        return redirect()->route('building-certificates.index', ['tab' => 'all'])->with('status', 'Certificate removed.');
    }
}
