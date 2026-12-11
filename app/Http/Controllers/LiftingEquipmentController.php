<?php

namespace App\Http\Controllers;

use App\Models\Building;
use App\Models\LiftingEquipment;
use App\Models\LiftingExamination;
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
 * Lifting equipment (LOLER): what can lift what, and the thorough
 * examinations that say it is still safe to use.
 */
class LiftingEquipmentController extends Controller
{
    public const TABS = ['attention' => 'Needs attention', 'all' => 'All in use', 'retired' => 'Retired'];

    public function index(Request $request): View
    {
        $tab = $request->query('tab');
        $tab = is_string($tab) && array_key_exists($tab, self::TABS) ? $tab : 'attention';
        $search = trim((string) $request->query('q', ''));

        $items = LiftingEquipment::with(['building', 'lastExamination'])
            ->when($tab === 'retired', fn ($query) => $query->whereNotNull('retired_on'), fn ($query) => $query->inUse())
            ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->whereRaw('lower(reference) like ? escape \'!\'', [Like::contains(mb_strtolower($search))])
                ->orWhereRaw('lower(name) like ? escape \'!\'', [Like::contains(mb_strtolower($search))])
                ->orWhereRaw('lower(location) like ? escape \'!\'', [Like::contains(mb_strtolower($search))])))
            ->orderBy('reference')->get();

        $inUse = $tab === 'retired' ? collect() : $items;
        $order = ['unsafe' => 0, 'repair_overdue' => 0, 'never' => 1, 'overdue' => 2, 'defects' => 3, 'due' => 4, 'ok' => 5, 'retired' => 6];
        if ($tab === 'attention') {
            $items = $items->filter(fn (LiftingEquipment $item): bool => $item->status() !== 'ok')
                ->sortBy(fn (LiftingEquipment $item): string => $order[$item->status()].($item->nextDueOn()?->format('Ymd') ?? '0'))->values();
        }

        return view('lifting.index', [
            'tab' => $tab,
            'search' => $search,
            'items' => $items,
            'counts' => $tab === 'retired' ? null : $inUse->countBy(fn (LiftingEquipment $item): string => $item->status()),
            'buildings' => Building::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function show(LiftingEquipment $equipment): View
    {
        $equipment->load(['building', 'lastExamination', 'examinations']);

        return view('lifting.show', [
            'item' => $equipment,
            'reports' => Attachables::filesForEach('lifting_examination', $equipment->examinations->modelKeys()),
            'canEdit' => CurrentUser::get()->can('lifting.edit'),
            'buildings' => Building::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $equipment = LiftingEquipment::create($this->validated($request));

        return redirect()->route('lifting.show', $equipment)->with('status', "Added {$equipment->reference}. Record its thorough examination before it is used.");
    }

    public function update(Request $request, LiftingEquipment $equipment): RedirectResponse
    {
        $equipment->update($this->validated($request, $equipment));

        return redirect()->route('lifting.show', $equipment)->with('status', 'Saved.');
    }

    /**
     * Take it out of use for good (it stays on file), or bring it back.
     */
    public function retire(LiftingEquipment $equipment): RedirectResponse
    {
        $retiring = $equipment->retired_on === null;
        $equipment->update(['retired_on' => $retiring ? today() : null]);

        return redirect()->route('lifting.show', $equipment)->with('status', $retiring ? "{$equipment->reference} retired." : "{$equipment->reference} is back in use.");
    }

    public function storeExamination(Request $request, LiftingEquipment $equipment, FileStore $files): RedirectResponse
    {
        abort_if($equipment->retired_on !== null, 422, 'That equipment has been retired.');
        $data = $request->validateWithBag('examination', [
            'examined_on' => ['required', 'date', 'before_or_equal:today'],
            'examiner' => ['required', 'string', 'max:120'],
            'result' => ['required', Rule::in(array_keys(LiftingExamination::RESULTS))],
            'defects' => ['nullable', 'string', 'max:500', Rule::requiredIf($request->input('result') !== 'pass')],
            'fix_by' => ['nullable', 'date', 'after_or_equal:examined_on', Rule::requiredIf($request->input('result') === 'defects')],
            'report_ref' => ['nullable', 'string', 'max:40'],
            'report' => ['nullable', 'file'],
        ], [
            'examined_on.before_or_equal' => 'The examination can’t be in the future.',
            'report.uploaded' => 'The report couldn’t be uploaded; it may be larger than the server allows.',
            'defects.required' => 'List the defects the examiner found.',
            'fix_by.required' => 'Say when the defects must be fixed by.',
            'fix_by.after_or_equal' => 'The fix-by date can’t be before the examination.',
        ]);

        $report = $request->file('report');
        if ($report !== null) {
            $files->assertAcceptableFor($report, 'report', 'examination');
        }
        unset($data['report']);
        if ($data['result'] === 'pass') {
            $data['defects'] = $data['fix_by'] = null;
        }
        $me = CurrentUser::get();
        $examination = DB::connection($equipment->getConnectionName())->transaction(function () use ($equipment, $data, $me, $report, $files): LiftingExamination {
            $examination = $equipment->examinations()->create($data + ['user_id' => $me->id]);
            if ($report !== null) {
                $files->attach($me, 'lifting_examination', (string) $examination->id, $report);
            }

            return $examination;
        });
        $equipment->load('lastExamination');

        return redirect()->route('lifting.show', $equipment)->with('status', match (true) {
            $data['result'] === 'fail' && ! $equipment->lastExamination->is($examination) => "Examination saved. The one on {$equipment->lastExamination->examined_on->format('j M Y')} is later, so it still decides whether {$equipment->reference} can be used.",
            $data['result'] === 'fail' => "{$equipment->reference} is not safe to use. Take it out of service and label it until it is repaired and re-examined.",
            $data['result'] === 'defects' => "Examination saved. Fix the defects by {$examination->fix_by->format('j M Y')}.",
            default => "Examination saved. Next one due {$equipment->nextDueOn()->format('j M Y')}.",
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?LiftingEquipment $equipment = null): array
    {
        $request->merge(['reference' => Str::upper(trim((string) $request->input('reference')))]);

        $validator = validator($request->all(), [
            'reference' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9-]+$/', Rule::unique(LiftingEquipment::class, 'reference')->ignore($equipment)],
            'name' => ['required', 'string', 'max:120'],
            'kind' => ['required', Rule::in(array_keys(LiftingEquipment::KINDS))],
            'building_id' => ['nullable', 'integer', Rule::exists(Building::class, 'id')],
            'location' => ['nullable', 'string', 'max:120'],
            'swl_kg' => ['required', 'integer', 'min:1', 'max:1000000'],
            'lifts_people' => ['nullable', 'boolean'],
            'exam_months' => ['required', 'integer', Rule::in(array_keys(LiftingEquipment::EXAM_MONTHS))],
        ], [
            'reference.unique' => 'There is already equipment with that reference.',
            'reference.regex' => 'Use letters, numbers and dashes only.',
            'swl_kg.required' => 'Give the safe working load.',
        ])->after(function (Validator $validator) use ($request): void {
            if ((int) $request->input('exam_months') !== 6 && LiftingEquipment::needsSixMonthly((string) $request->input('kind'), $request->boolean('lifts_people'))) {
                $validator->errors()->add('exam_months', 'Equipment that lifts people, and lifting accessories, must be examined every 6 months.');
            }
        });
        $validator->validateWithBag('item');

        return $validator->validated() + ['lifts_people' => false];
    }
}
