<?php

namespace App\Http\Controllers;

use App\Models\Building;
use App\Models\FireRiskAction;
use App\Models\FireRiskAssessment;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Fire risk assessments: the one in force for each building, when it is
 * due for review, and the actions it raised.
 */
class FireRiskController extends Controller
{
    public function index(): View
    {
        $current = FireRiskAssessment::currentByBuilding();
        $buildings = Building::orderBy('name')->get(['id', 'name']);

        return view('fire-risk.index', [
            'buildings' => $buildings,
            'current' => $current,
            'missing' => $buildings->filter(fn (Building $building): bool => ! $current->has($building->id))->count(),
            'reviewsLate' => $current->filter(fn (FireRiskAssessment $assessment): bool => $assessment->reviewStatus() === 'overdue')->count(),
            'actionsLate' => $current->sum(fn (FireRiskAssessment $assessment): int => $assessment->overdueActionCount()),
        ]);
    }

    public function show(FireRiskAssessment $assessment): View
    {
        $assessment->load(['building', 'user', 'actions.doneBy']);
        $isCurrent = FireRiskAssessment::where('building_id', $assessment->building_id)
            ->orderByDesc('assessed_on')->orderByDesc('id')->value('id') === $assessment->id;
        if ($isCurrent) {
            $assessment->loadEarlierOpenActions();
        }

        return view('fire-risk.show', [
            'assessment' => $assessment,
            'history' => FireRiskAssessment::where('building_id', $assessment->building_id)->whereKeyNot($assessment->id)
                ->orderByDesc('assessed_on')->orderByDesc('id')->get(),
            'isCurrent' => $isCurrent,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('assessment', [
            'building_id' => ['required', 'integer', Rule::exists(Building::class, 'id')],
            'assessed_on' => ['required', 'date', 'before_or_equal:today'],
            'assessor' => ['required', 'string', 'max:120'],
            'risk_level' => ['required', Rule::in(array_keys(FireRiskAssessment::RISK_LEVELS))],
            'review_months' => ['required', 'integer', Rule::in(array_keys(FireRiskAssessment::REVIEW_MONTHS))],
            'summary' => ['nullable', 'string', 'max:1000'],
        ], [
            'building_id.required' => 'Choose the building.',
            'assessed_on.before_or_equal' => 'The assessment can’t be in the future.',
        ]);

        $assessment = FireRiskAssessment::create([...$data, 'user_id' => CurrentUser::get()->id]);

        return redirect()->route('fire-risk.show', $assessment)
            ->with('status', "Assessment recorded. Review it by {$assessment->reviewDueOn()->format('j M Y')}. Add the actions it found below.");
    }

    public function storeAction(Request $request, FireRiskAssessment $assessment): RedirectResponse
    {
        $data = $request->validateWithBag('action', [
            'description' => ['required', 'string', 'max:300'],
            'priority' => ['required', Rule::in(array_keys(FireRiskAction::PRIORITIES))],
            'due_on' => ['nullable', 'date', 'after_or_equal:'.$assessment->assessed_on->toDateString()],
        ], ['due_on.after_or_equal' => 'It can’t be due before the assessment.']);

        $dueOn = $data['due_on'] ?? $assessment->assessed_on->copy()->addDays(FireRiskAction::PRIORITIES[$data['priority']]['days'])->toDateString();
        $assessment->actions()->create(['description' => $data['description'], 'priority' => $data['priority'], 'due_on' => $dueOn]);

        return redirect()->route('fire-risk.show', $assessment)->with('status', 'Action added.');
    }

    public function completeAction(Request $request, FireRiskAssessment $assessment, FireRiskAction $action): RedirectResponse
    {
        abort_unless($action->fire_risk_assessment_id === $assessment->id, 404);
        $data = $request->validateWithBag('done', ['note' => ['nullable', 'string', 'max:300'], 'from' => ['nullable', 'integer']]);

        $marked = FireRiskAction::whereKey($action->id)->whereNull('done_on')
            ->update(['done_on' => today(), 'done_by_id' => CurrentUser::get()->id, 'note' => $data['note'] ?? null, 'updated_at' => now()]);
        // Marked from a later assessment of the building: go back there.
        $back = isset($data['from']) ? FireRiskAssessment::where('building_id', $assessment->building_id)->find($data['from']) : null;

        return redirect()->route('fire-risk.show', $back ?? $assessment)->with('status', $marked > 0 ? 'Action marked done.' : 'That action was already done.');
    }
}
