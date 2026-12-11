<?php

namespace App\Http\Controllers;

use App\Models\ContinuityExercise;
use App\Models\ContinuityPlan;
use App\Models\User;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Business continuity plans: what to do when something big goes wrong,
 * with each plan tested regularly and the lessons kept.
 */
class ContinuityPlanController extends Controller
{
    public function index(): View
    {
        $plans = ContinuityPlan::with(['owner', 'latestExercise'])->orderBy('title')->get();

        return view('continuity.index', [
            'plans' => $plans,
            'testsDue' => $plans->filter(fn (ContinuityPlan $plan): bool => $plan->isTestDue())->count(),
            'withIssues' => $plans->filter(fn (ContinuityPlan $plan): bool => in_array($plan->latestExercise?->result, ['issues', 'failed'], true))->count(),
        ]);
    }

    public function create(): View
    {
        return view('continuity.form', ['plan' => new ContinuityPlan(['recovery_hours' => 24, 'test_every_months' => 12]), 'people' => User::orderBy('name')->get(['id', 'name'])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $plan = ContinuityPlan::create($this->validated($request));

        return redirect()->route('continuity.show', $plan)->with('status', 'Plan saved. Test it to make sure it works.');
    }

    public function show(ContinuityPlan $continuityPlan): View
    {
        return view('continuity.show', [
            'plan' => $continuityPlan->load(['owner', 'latestExercise']),
            'history' => $continuityPlan->exercises()->with(['testedBy', 'plan'])->orderByDesc('tested_on')->orderByDesc('id')->get(),
        ]);
    }

    public function edit(ContinuityPlan $continuityPlan): View
    {
        return view('continuity.form', ['plan' => $continuityPlan, 'people' => User::orderBy('name')->get(['id', 'name'])]);
    }

    public function update(Request $request, ContinuityPlan $continuityPlan): RedirectResponse
    {
        $continuityPlan->update($this->validated($request));

        return redirect()->route('continuity.show', $continuityPlan)->with('status', 'Saved.');
    }

    public function test(Request $request, ContinuityPlan $continuityPlan): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($continuityPlan->mayBeTestedBy($me), 403);

        $data = $request->validateWithBag('test', [
            'tested_on' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.today()->subYear()->toDateString()],
            'kind' => ['required', Rule::in(array_keys(ContinuityExercise::KINDS))],
            'result' => ['required', Rule::in(array_keys(ContinuityExercise::RESULTS))],
            'recovered_in_hours' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'notes' => ['required', 'string', 'max:1000'],
            'lessons' => ['nullable', 'string', 'max:1000', 'required_unless:result,passed'],
        ], [
            'tested_on.before_or_equal' => 'That date hasn’t come yet.',
            'notes.required' => 'Say what was tested and who took part.',
            'lessons.required_unless' => 'Say what has to change in the plan.',
        ]);

        $continuityPlan->exercises()->create([...$data, 'lessons' => filled($data['lessons'] ?? null) ? trim($data['lessons']) : null, 'tested_by_id' => $me->id]);
        $continuityPlan->load('latestExercise');

        return redirect()->route('continuity.show', $continuityPlan)->with('status', 'Test recorded. Next one due by '.$continuityPlan->testDueOn()->format('j M Y').'.'
            .(isset($data['recovered_in_hours']) && (int) $data['recovered_in_hours'] > $continuityPlan->recovery_hours ? ' Recovery took longer than the plan allows.' : ''));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'scenario' => ['required', 'string', 'max:1000'],
            'owner_id' => ['nullable', 'integer', Rule::exists(User::class, 'id')],
            'recovery_hours' => ['required', 'integer', 'min:1', 'max:2000'],
            'first_steps' => ['required', 'string', 'max:5000'],
            'contacts' => ['nullable', 'string', 'max:1000'],
            'fallback' => ['nullable', 'string', 'max:1000'],
            'test_every_months' => ['required', 'integer', 'min:1', 'max:36'],
        ], [
            'title.required' => 'Name the plan, e.g. “Loss of the main warehouse”.',
            'scenario.required' => 'Say what has happened when this plan is used.',
            'first_steps.required' => 'Say what to do first.',
        ]);
    }
}
