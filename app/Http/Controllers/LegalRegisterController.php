<?php

namespace App\Http\Controllers;

use App\Models\LegalEvaluation;
use App\Models\LegalRequirement;
use App\Models\User;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The legal register: the laws and regulations that apply, how they
 * apply, who owns each, and regular evaluations of whether we comply.
 */
class LegalRegisterController extends Controller
{
    public function index(Request $request): View
    {
        $area = array_key_exists((string) $request->query('area'), LegalRequirement::AREAS) ? (string) $request->query('area') : null;
        $requirements = LegalRequirement::with(['owner', 'latestEvaluation'])->orderBy('title')->get();

        return view('legal.index', [
            'area' => $area,
            'requirements' => $requirements->when($area, fn ($all) => $all->where('area', $area))->values(),
            'count' => $requirements->count(),
            'fallingShort' => $requirements->filter(fn (LegalRequirement $requirement): bool => $requirement->isFallingShort())->count(),
            'due' => $requirements->filter(fn (LegalRequirement $requirement): bool => $requirement->isEvaluationDue())->count(),
        ]);
    }

    public function create(): View
    {
        return view('legal.form', ['requirement' => new LegalRequirement(['area' => 'health_safety', 'evaluate_every_months' => 12]), 'people' => User::orderBy('name')->get(['id', 'name'])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $requirement = LegalRequirement::create($this->validated($request));

        return redirect()->route('legal.show', $requirement)->with('status', 'Added to the register. Record its first evaluation.');
    }

    public function show(LegalRequirement $legalRequirement): View
    {
        return view('legal.show', [
            'requirement' => $legalRequirement->load(['owner', 'latestEvaluation']),
            'evaluations' => $legalRequirement->evaluations()->with('evaluatedBy')->orderByDesc('evaluated_on')->orderByDesc('id')->get(),
        ]);
    }

    public function edit(LegalRequirement $legalRequirement): View
    {
        return view('legal.form', ['requirement' => $legalRequirement, 'people' => User::orderBy('name')->get(['id', 'name'])]);
    }

    public function update(Request $request, LegalRequirement $legalRequirement): RedirectResponse
    {
        $legalRequirement->update($this->validated($request));

        return redirect()->route('legal.show', $legalRequirement)->with('status', 'Saved.');
    }

    public function evaluate(Request $request, LegalRequirement $legalRequirement): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($legalRequirement->mayBeEvaluatedBy($me), 403);

        $data = $request->validateWithBag('evaluate', [
            'evaluated_on' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.today()->subYear()->toDateString()],
            'result' => ['required', Rule::in(array_keys(LegalEvaluation::RESULTS))],
            'note' => ['nullable', 'string', 'max:1000', 'required_unless:result,compliant'],
        ], [
            'evaluated_on.before_or_equal' => 'That date hasn’t come yet.',
            'note.required_unless' => 'Say where it falls short and what’s being done about it.',
        ]);

        $legalRequirement->evaluations()->create([...$data, 'note' => filled($data['note'] ?? null) ? trim($data['note']) : null, 'evaluated_by_id' => $me->id]);

        return redirect()->route('legal.show', $legalRequirement)->with('status', 'Evaluation recorded. Next one due by '.$legalRequirement->load('latestEvaluation')->evaluationDueOn()->format('j M Y').'.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'area' => ['required', Rule::in(array_keys(LegalRequirement::AREAS))],
            'applies_how' => ['required', 'string', 'max:1000'],
            'owner_id' => ['nullable', 'integer', Rule::exists(User::class, 'id')],
            'evaluate_every_months' => ['required', 'integer', 'min:1', 'max:60'],
        ], [
            'title.required' => 'Name the law or regulation.',
            'applies_how.required' => 'Say how it applies to us and what it makes us do.',
        ]);
    }
}
