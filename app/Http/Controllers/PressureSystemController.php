<?php

namespace App\Http\Controllers;

use App\Models\Building;
use App\Models\PressureExamination;
use App\Models\PressureSystem;
use App\Services\Files\FileStore;
use App\Support\Attachables;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Pressure systems: compressors, boilers and autoclaves, each with a
 * written scheme of examination and the examinations it sets.
 */
class PressureSystemController extends Controller
{
    public const TABS = ['attention' => 'Needs attention', 'all' => 'All in use', 'retired' => 'Retired'];

    public function index(Request $request): View
    {
        $tab = $request->query('tab');
        $tab = is_string($tab) && array_key_exists($tab, self::TABS) ? $tab : 'attention';
        $search = trim((string) $request->query('q', ''));

        $inUse = PressureSystem::with(['building', 'lastExamination'])->inUse()->orderBy('reference')->get();
        $systems = ($tab === 'retired' ? PressureSystem::with(['building', 'lastExamination'])->whereNotNull('retired_on')->orderBy('reference')->get() : $inUse)
            ->when($search !== '', fn ($systems) => $systems->filter(fn (PressureSystem $system): bool => Str::contains(
                mb_strtolower($system->reference.' '.$system->name.' '.$system->kindLabel().' '.$system->location), mb_strtolower($search),
            )));

        $order = ['unsafe' => 0, 'repairs' => 1, 'no_scheme' => 2, 'never' => 3, 'overdue' => 4, 'due' => 5, 'ok' => 6, 'retired' => 7];
        if ($tab === 'attention') {
            $systems = $systems->filter(fn (PressureSystem $system): bool => $system->status() !== 'ok' || $system->lastExamination?->repairsOutstanding())
                ->sortBy(fn (PressureSystem $system): string => $order[$system->status()].($system->nextDueOn()?->format('Ymd') ?? '0'));
        }

        return view('pressure.index', [
            'tab' => $tab,
            'search' => $search,
            'systems' => $systems->values(),
            'counts' => $inUse->countBy(fn (PressureSystem $system): string => $system->status()),
            'repairsOpen' => $inUse->filter(fn (PressureSystem $system): bool => (bool) $system->lastExamination?->repairsOutstanding())->count(),
            'buildings' => Building::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function show(PressureSystem $pressureSystem): View
    {
        $pressureSystem->load(['building', 'lastExamination', 'examinations.user']);

        return view('pressure.show', [
            'system' => $pressureSystem,
            'reports' => Attachables::filesForEach('pressure_examination', $pressureSystem->examinations->modelKeys()),
            'canEdit' => CurrentUser::get()->can('pressure.edit'),
            'buildings' => Building::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $system = PressureSystem::create($this->validated($request));

        return redirect()->route('pressure.show', $system)->with('status', "Added {$system->reference}. "
            .($system->hasScheme() ? 'Record its last examination.' : 'Add its written scheme of examination before it is used.'));
    }

    public function update(Request $request, PressureSystem $pressureSystem): RedirectResponse
    {
        $pressureSystem->update($this->validated($request, $pressureSystem));

        return redirect()->route('pressure.show', $pressureSystem)->with('status', 'Saved.');
    }

    public function retire(PressureSystem $pressureSystem): RedirectResponse
    {
        $retiring = $pressureSystem->retired_on === null;
        $pressureSystem->update(['retired_on' => $retiring ? today() : null]);

        return redirect()->route('pressure.show', $pressureSystem)->with('status', $retiring ? "{$pressureSystem->reference} retired." : "{$pressureSystem->reference} is back in use.");
    }

    /**
     * Records an examination under the written scheme. Repairs need a date
     * and findings; an unsafe result takes it out of use until it passes
     * again.
     */
    public function storeExamination(Request $request, PressureSystem $pressureSystem, FileStore $files): RedirectResponse
    {
        abort_if($pressureSystem->retired_on !== null, 422, 'That system has been retired.');
        abort_unless($pressureSystem->hasScheme(), 422, 'Add its written scheme of examination first.');

        $data = $request->validateWithBag('examination', [
            'examined_on' => ['required', 'date', 'before_or_equal:today'],
            'examiner' => ['required', 'string', 'max:120'],
            'result' => ['required', Rule::in(array_keys(PressureExamination::RESULTS))],
            'repairs_by' => ['nullable', 'date', 'required_if:result,repairs', 'prohibited_unless:result,repairs', 'after:examined_on'],
            'findings' => ['nullable', 'string', 'max:500', 'required_unless:result,safe'],
            'report_ref' => ['nullable', 'string', 'max:40'],
            'report' => ['nullable', 'file'],
        ], [
            'examined_on.before_or_equal' => 'The examination can’t be in the future.',
            'report.uploaded' => 'The report couldn’t be uploaded; it may be larger than the server allows.',
            'repairs_by.required_if' => 'Give the date the examiner set for the repairs.',
            'repairs_by.prohibited_unless' => 'Only an examination that asks for repairs has a repair date.',
            'repairs_by.after' => 'The repair date has to be after the examination.',
            'findings.required_unless' => 'Say what the examiner found.',
        ]);

        $report = $request->file('report');
        if ($report !== null) {
            $files->assertAcceptableFor($report, 'report', 'examination');
        }
        unset($data['report']);

        $me = CurrentUser::get();
        $examination = DB::connection($pressureSystem->getConnectionName())->transaction(function () use ($pressureSystem, $data, $me, $report, $files): PressureExamination {
            $examination = $pressureSystem->examinations()->create([...$data, 'findings' => filled($data['findings'] ?? null) ? trim($data['findings']) : null, 'user_id' => $me->id]);
            if ($report !== null) {
                $files->attach($me, 'pressure_examination', (string) $examination->id, $report);
            }

            return $examination;
        });
        $pressureSystem->load('lastExamination');

        return redirect()->route('pressure.show', $pressureSystem)->with('status', match (true) {
            $data['result'] === 'unsafe' && ! $pressureSystem->lastExamination->is($examination) => "Examination saved. The one on {$pressureSystem->lastExamination->examined_on->format('j M Y')} is later, so it still decides whether {$pressureSystem->reference} can be used.",
            $data['result'] === 'unsafe' => "{$pressureSystem->reference} is unsafe. Take it out of use now, and don’t use it again until it has been repaired and examined.",
            $data['result'] === 'repairs' => 'Examination saved. Repairs needed by '.$examination->repairs_by->format('j M Y').'; mark them done here when they are.',
            default => 'Examination saved. Next one due by '.$pressureSystem->nextDueOn()->format('j M Y').'.',
        });
    }

    /**
     * Marks the repairs an examination asked for as done.
     */
    public function repaired(Request $request, PressureSystem $pressureSystem, PressureExamination $examination): RedirectResponse
    {
        $data = $request->validateWithBag('repairs', [
            'repairs_done_on' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.$examination->examined_on->toDateString()],
        ], [
            'repairs_done_on.before_or_equal' => 'That date hasn’t come yet.',
            'repairs_done_on.after_or_equal' => 'The repairs can’t be done before the examination that found them.',
        ]);

        $changed = PressureExamination::whereKey($examination->id)->where('result', 'repairs')->whereNull('repairs_done_on')
            ->update(['repairs_done_on' => $data['repairs_done_on'], 'updated_at' => now()]);
        abort_unless($changed === 1, 409, 'Those repairs have already been marked done; reload the page.');

        return redirect()->route('pressure.show', $pressureSystem)->with('status', 'Repairs marked done.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?PressureSystem $system = null): array
    {
        $request->merge(['reference' => Str::upper(trim((string) $request->input('reference')))]);

        return $request->validateWithBag('system', [
            'reference' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9 -]+$/', Rule::unique(PressureSystem::class, 'reference')->ignore($system)],
            'name' => ['required', 'string', 'max:120'],
            'kind' => ['required', Rule::in(array_keys(PressureSystem::KINDS))],
            'building_id' => ['nullable', 'integer', Rule::exists(Building::class, 'id')],
            'location' => ['nullable', 'string', 'max:120'],
            'safe_limit_bar' => ['nullable', 'numeric', 'min:0.1', 'max:99999'],
            'scheme_ref' => ['nullable', 'string', 'max:40', 'required_with:scheme_by'],
            'scheme_by' => ['nullable', 'string', 'max:120', 'required_with:scheme_ref'],
            'scheme_on' => ['nullable', 'date', 'before_or_equal:today'],
            'exam_months' => ['required', 'integer', Rule::in(array_keys(PressureSystem::EXAM_MONTHS))],
        ], [
            'reference.unique' => 'There is already a system with that reference.',
            'reference.regex' => 'Use letters, numbers, spaces and dashes only.',
            'scheme_ref.required_with' => 'Give the scheme’s reference too.',
            'scheme_by.required_with' => 'Say which competent person drew up the scheme.',
            'scheme_on.before_or_equal' => 'That date hasn’t come yet.',
        ]);
    }
}
