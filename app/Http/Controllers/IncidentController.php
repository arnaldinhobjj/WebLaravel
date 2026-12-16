<?php

namespace App\Http\Controllers;

use App\Models\Building;
use App\Models\Incident;
use App\Models\User;
use App\Services\Files\FileStore;
use App\Support\CurrentUser;
use App\Support\Like;
use App\Support\UrgentAlerts;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Incident reports: anyone may report one and follow their own; people who
 * see every incident and may edit them investigate and close them.
 */
class IncidentController extends Controller
{
    public const PER_PAGE = 25;

    public function index(Request $request): View
    {
        $me = CurrentUser::get();
        $tab = array_key_exists($chosen = (string) $request->string('tab'), Incident::TABS) ? $chosen : 'active';
        $filters = [
            'type' => array_key_exists($type = (string) $request->string('type'), Incident::TYPES) ? $type : '',
            'severity' => array_key_exists($severity = (string) $request->string('severity'), Incident::SEVERITIES) ? $severity : '',
            'q' => trim((string) $request->string('q')),
        ];

        $filtered = fn (): Builder => Incident::visibleTo($me)
            ->when($filters['type'] !== '', fn (Builder $query) => $query->where('type', $filters['type']))
            ->when($filters['severity'] !== '', fn (Builder $query) => $query->where('severity', $filters['severity']))
            ->when($filters['q'] !== '', function (Builder $query) use ($filters): void {
                $like = Like::contains(mb_strtolower($filters['q']));
                $query->where(fn (Builder $match) => $match->whereRaw('lower(title) like ? escape \'!\'', [$like])->orWhereRaw('lower(location) like ? escape \'!\'', [$like]));
            });

        $lastInjury = Incident::where('type', 'injury')->max('occurred_at');

        return view('incidents.index', [
            'incidents' => $filtered()->inTab($tab)->with(['reporter', 'owner'])->orderByDesc('occurred_at')->orderByDesc('id')->paginate(self::PER_PAGE)->withQueryString(),
            'counts' => collect(Incident::TABS)->map(fn (string $label, string $key): int => $filtered()->inTab($key)->count()),
            'tab' => $tab,
            'filters' => $filters,
            'daysSinceInjury' => $lastInjury === null ? null : (int) now()->startOfDay()->diffInDays(Carbon::parse($lastInjury)->startOfDay(), true),
            'seesAll' => $me->hasPermission('incidents.view_all'),
        ]);
    }

    public function create(): View
    {
        return view('incidents.create', ['buildings' => Building::orderBy('name')->get(['id', 'name', 'code'])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'type' => ['required', Rule::in(array_keys(Incident::TYPES))],
            'severity' => ['required', Rule::in(array_keys(Incident::SEVERITIES))],
            'location' => ['nullable', 'string', 'max:120'],
            'building_id' => ['nullable', 'integer', Rule::exists(Building::class, 'id')],
            'occurred_at' => ['required', 'date', 'before_or_equal:now', 'after:'.now()->subYears(5)->toDateString()],
            'description' => ['required', 'string', 'max:10000'],
            'photos' => ['nullable', 'array', 'max:10'],
            'photos.*' => ['file', 'image'],
        ]);
        $photos = array_values($request->file('photos', []));
        foreach ($photos as $photo) {
            app(FileStore::class)->assertAcceptableFor($photo, 'photos');
        }
        unset($data['photos']);

        $me = CurrentUser::get();
        $incident = Incident::create($data + ['reported_by_id' => $me->id, 'status' => 'open']);
        foreach ($photos as $photo) {
            app(FileStore::class)->attach($me, 'incident', (string) $incident->id, $photo);
        }
        // Only the number and severity leave Fort Vale; the details stay behind the incident's own access.
        if (in_array($incident->severity, ['high', 'critical'], true)) {
            app(UrgentAlerts::class)->send('incident', "{$incident->severityLabel()} incident #{$incident->id} reported.", route('incidents.show', $incident, false));
        }

        return redirect()->route('incidents.show', $incident)->with('status', "Incident #{$incident->id} reported. Thank you.");
    }

    public function show(Incident $incident): View
    {
        $me = CurrentUser::get();
        abort_unless($incident->isVisibleTo($me), 404);

        return view('incidents.show', [
            'incident' => $incident->load(['reporter', 'owner', 'building', 'notes.user', 'correctiveActions.owner', 'correctiveActions.doneBy']),
            'me' => $me,
            'canInvestigate' => $me->hasPermission('incidents.edit'),
            'investigators' => User::orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * Status, severity, investigator and outcome. Closing needs an outcome.
     */
    public function update(Request $request, Incident $incident): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($incident->isVisibleTo($me), 404);

        $data = $request->validate([
            'status' => ['sometimes', Rule::in(array_keys(Incident::STATUSES))],
            'severity' => ['sometimes', Rule::in(array_keys(Incident::SEVERITIES))],
            'owner_id' => ['sometimes', 'nullable', 'integer', Rule::exists(User::class, 'id')],
            'outcome' => ['sometimes', 'nullable', 'string', 'max:10000'],
        ]);

        $outcome = array_key_exists('outcome', $data) ? trim((string) $data['outcome']) : (string) $incident->outcome;
        if (($data['status'] ?? $incident->status) === 'closed' && $outcome === '') {
            throw ValidationException::withMessages(['outcome' => 'Write what was found and done before closing the incident.']);
        }

        $changed = $incident->applyChanges(array_intersect_key($data, array_flip(['status', 'severity', 'owner_id'])), $me);

        if (array_key_exists('outcome', $data) && $outcome !== (string) $incident->outcome) {
            $incident->update(['outcome' => $outcome === '' ? null : $outcome]);
            $incident->notes()->create(['user_id' => $me->id, 'change' => 'updated the outcome']);
            $changed[] = 'outcome';
        }

        return back()->with('status', $changed === [] ? 'Nothing changed.' : 'Incident updated.');
    }

    /**
     * The guided root-cause analysis: 5 whys, fishbone factors, and the root cause.
     */
    public function updateRootCause(Request $request, Incident $incident): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($incident->isVisibleTo($me), 404);

        $data = $request->validate([
            'whys' => ['nullable', 'array', 'max:'.Incident::WHYS],
            'whys.*' => ['nullable', 'string', 'max:500'],
            'fishbone' => ['nullable', 'array'],
            'fishbone.*' => ['nullable', 'string', 'max:1000'],
            'root_cause' => ['nullable', 'string', 'max:1000'],
        ]);

        $analysis = [
            'whys' => array_map(fn (int $step): string => trim((string) ($data['whys'][$step] ?? '')), range(0, Incident::WHYS - 1)),
            'fishbone' => collect(Incident::FISHBONE)->map(fn (string $label, string $branch): string => trim((string) ($data['fishbone'][$branch] ?? '')))->all(),
            'root_cause' => trim((string) ($data['root_cause'] ?? '')),
        ];
        if ($analysis === $incident->rootCause()) {
            return redirect()->to(route('incidents.show', $incident).'#root-cause')->with('status', 'Nothing changed.');
        }

        $incident->update(['root_cause_analysis' => $analysis]);
        $incident->notes()->create(['user_id' => $me->id, 'change' => 'updated the root-cause analysis']);

        return redirect()->to(route('incidents.show', $incident).'#root-cause')->with('status', 'Root-cause analysis saved.');
    }

    /**
     * The RIDDOR check: is it reportable to HSE, under which heading, and when it was reported.
     */
    public function updateRiddor(Request $request, Incident $incident): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($incident->isVisibleTo($me), 404);

        $data = $request->validate([
            'riddor_category' => ['required', Rule::in(array_keys(Incident::RIDDOR))],
            'riddor_reported_on' => ['nullable', 'date', 'before_or_equal:today', 'after_or_equal:'.$incident->occurred_at->toDateString()],
            'riddor_reference' => ['nullable', 'string', 'max:40'],
        ], [], ['riddor_category' => 'answer', 'riddor_reported_on' => 'date reported']);

        $reportable = $data['riddor_category'] !== 'none';
        $changes = [
            'riddor_category' => $data['riddor_category'],
            'riddor_reported_on' => $reportable ? ($data['riddor_reported_on'] ?? null) : null,
            'riddor_reference' => $reportable ? (trim((string) ($data['riddor_reference'] ?? '')) ?: null) : null,
        ];
        $incident->update($changes);
        if ($incident->wasChanged()) {
            $label = Incident::RIDDOR[$changes['riddor_category']]['label'];
            $incident->notes()->create(['user_id' => $me->id, 'change' => match (true) {
                ! $reportable => 'marked it as not reportable under RIDDOR',
                $changes['riddor_reported_on'] !== null => "recorded the RIDDOR report ({$label})",
                default => "marked it as reportable under RIDDOR: {$label}",
            }]);
        }

        return redirect()->to(route('incidents.show', $incident).'#riddor')->with('status', 'RIDDOR check saved.');
    }

    /**
     * A note on the timeline, from an investigator or the person who reported it.
     */
    public function storeNote(Request $request, Incident $incident): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($incident->isVisibleTo($me), 404);
        abort_unless($me->hasPermission('incidents.edit') || $incident->reported_by_id === $me->id, 403);

        $data = $request->validate(['body' => ['required', 'string', 'max:10000']]);
        $incident->notes()->create(['user_id' => $me->id, 'body' => $data['body']]);
        $incident->touch();

        return redirect()->to(route('incidents.show', $incident).'#timeline')->with('status', 'Note added.');
    }
}
