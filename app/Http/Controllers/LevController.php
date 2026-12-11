<?php

namespace App\Http\Controllers;

use App\Models\Building;
use App\Models\LevExamination;
use App\Models\LevSystem;
use App\Services\Files\FileStore;
use App\Support\Attachables;
use App\Support\CurrentUser;
use App\Support\Like;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Illuminate\View\View;

/**
 * Local exhaust ventilation: the extraction systems and the thorough
 * examinations that show they still pull enough air.
 */
class LevController extends Controller
{
    public const TABS = ['attention' => 'Needs attention', 'all' => 'All in use', 'retired' => 'Retired'];

    public function index(Request $request): View
    {
        $tab = $request->query('tab');
        $tab = is_string($tab) && array_key_exists($tab, self::TABS) ? $tab : 'attention';
        $search = trim((string) $request->query('q', ''));

        $systems = LevSystem::with(['building', 'lastExamination'])
            ->when($tab === 'retired', fn ($query) => $query->whereNotNull('retired_on'), fn ($query) => $query->inUse())
            ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->whereRaw('lower(reference) like ? escape \'!\'', [Like::contains(mb_strtolower($search))])
                ->orWhereRaw('lower(name) like ? escape \'!\'', [Like::contains(mb_strtolower($search))])
                ->orWhereRaw('lower(controls) like ? escape \'!\'', [Like::contains(mb_strtolower($search))])))
            ->orderBy('reference')->get();

        $counts = $tab === 'retired' ? null : $systems->countBy(fn (LevSystem $system): string => $system->status());
        $order = ['failed' => 0, 'never' => 1, 'overdue' => 2, 'due' => 3, 'ok' => 4, 'retired' => 5];
        if ($tab === 'attention') {
            $systems = $systems->filter(fn (LevSystem $system): bool => $system->status() !== 'ok')
                ->sortBy(fn (LevSystem $system): string => $order[$system->status()].($system->nextDueOn()?->format('Ymd') ?? '0'))->values();
        }

        return view('lev.index', [
            'tab' => $tab,
            'search' => $search,
            'systems' => $systems,
            'counts' => $counts,
            'buildings' => Building::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function show(LevSystem $system): View
    {
        $system->load(['building', 'lastExamination', 'examinations.user']);

        return view('lev.show', [
            'system' => $system,
            'reports' => Attachables::filesForEach('lev_examination', $system->examinations->modelKeys()),
            'canEdit' => CurrentUser::get()->can('lev.edit'),
            'buildings' => Building::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $system = LevSystem::create($this->validated($request));

        return redirect()->route('lev.show', $system)->with('status', "Added {$system->reference}. Record its last thorough examination.");
    }

    public function update(Request $request, LevSystem $system): RedirectResponse
    {
        $system->update($this->validated($request, $system));

        return redirect()->route('lev.show', $system)->with('status', 'Saved.');
    }

    public function retire(LevSystem $system): RedirectResponse
    {
        $retiring = $system->retired_on === null;
        $system->update(['retired_on' => $retiring ? today() : null]);

        return redirect()->route('lev.show', $system)->with('status', $retiring ? "{$system->reference} retired." : "{$system->reference} is back in use.");
    }

    /**
     * A pass can't be recorded with a face velocity below the design one:
     * the hood is no longer pulling what it was designed to.
     */
    public function storeExamination(Request $request, LevSystem $system, FileStore $files): RedirectResponse
    {
        abort_if($system->retired_on !== null, 422, 'That system has been retired.');
        $validator = validator($request->all(), [
            'examined_on' => ['required', 'date', 'before_or_equal:today'],
            'examiner' => ['required', 'string', 'max:120'],
            'result' => ['required', Rule::in(['pass', 'fail'])],
            'measured_velocity' => ['nullable', 'numeric', 'min:0', 'max:99.99'],
            'findings' => ['nullable', 'string', 'max:500', Rule::requiredIf($request->input('result') === 'fail')],
            'report_ref' => ['nullable', 'string', 'max:40'],
            'report' => ['nullable', 'file'],
        ], [
            'examined_on.before_or_equal' => 'The examination can’t be in the future.',
            'findings.required' => 'Say what the examiner found wrong.',
            'report.uploaded' => 'The report couldn’t be uploaded; it may be larger than the server allows.',
        ])->after(function (Validator $validator) use ($request, $system): void {
            $measured = $request->input('measured_velocity');
            if ($request->input('result') === 'pass' && $system->design_velocity !== null && is_numeric($measured) && (float) $measured < $system->design_velocity) {
                $validator->errors()->add('measured_velocity', 'That is below its design face velocity of '.number_format($system->design_velocity, 2).' m/s, so it can’t pass.');
            }
        });
        $data = $validator->validateWithBag('examination');
        $report = $request->file('report');
        if ($report !== null) {
            $files->assertAcceptableFor($report, 'report', 'examination');
        }

        $me = CurrentUser::get();
        $examination = DB::connection($system->getConnectionName())->transaction(function () use ($system, $data, $me, $report, $files): LevExamination {
            $examination = $system->examinations()->create([
                'examined_on' => $data['examined_on'], 'examiner' => $data['examiner'], 'passed' => $data['result'] === 'pass',
                'measured_velocity' => $data['measured_velocity'] ?? null, 'findings' => $data['findings'] ?? null,
                'report_ref' => $data['report_ref'] ?? null, 'user_id' => $me->id,
            ]);
            if ($report !== null) {
                $files->attach($me, 'lev_examination', (string) $examination->id, $report);
            }

            return $examination;
        });
        $system->load('lastExamination');

        return redirect()->route('lev.show', $system)->with('status', match (true) {
            $data['result'] === 'pass' => "Examination saved. Next one due {$system->nextDueOn()->format('j M Y')}.",
            ! $system->lastExamination->is($examination) => "Examination saved. The one on {$system->lastExamination->examined_on->format('j M Y')} is later, so it still decides whether {$system->reference} can be used.",
            default => "{$system->reference} failed. Stop the work it protects until it is repaired and re-tested, or use other controls such as RPE.",
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?LevSystem $system = null): array
    {
        $request->merge(['reference' => Str::upper(trim((string) $request->input('reference')))]);

        return $request->validateWithBag('system', [
            'reference' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9 -]+$/', Rule::unique(LevSystem::class, 'reference')->ignore($system)],
            'name' => ['required', 'string', 'max:120'],
            'controls' => ['required', 'string', 'max:160'],
            'building_id' => ['nullable', 'integer', Rule::exists(Building::class, 'id')],
            'location' => ['nullable', 'string', 'max:120'],
            'design_velocity' => ['nullable', 'numeric', 'min:0.01', 'max:99.99'],
            'exam_months' => ['required', 'integer', Rule::in(array_keys(LevSystem::EXAM_MONTHS))],
        ], [
            'reference.unique' => 'There is already a system with that reference.',
            'reference.regex' => 'Use letters, numbers, spaces and dashes only.',
            'controls.required' => 'Say what it takes away, e.g. welding fume or wood dust.',
        ]);
    }
}
