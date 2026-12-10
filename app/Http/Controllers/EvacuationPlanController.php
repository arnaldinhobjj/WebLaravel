<?php

namespace App\Http\Controllers;

use App\Models\Building;
use App\Models\EvacuationPlan;
use App\Models\User;
use App\Support\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Personal emergency evacuation plans. They hold health details, so each
 * is seen only by its person, their buddies, and those who see every plan.
 */
class EvacuationPlanController extends Controller
{
    public function index(): View
    {
        $me = CurrentUser::get();
        $seesAll = $me->can('peeps.view_all');

        $plans = EvacuationPlan::with(['user', 'building', 'buddies'])
            ->unless($seesAll, fn ($query) => $query->where(fn ($inner) => $inner
                ->where('user_id', $me->id)
                ->orWhereHas('buddies', fn (Builder $buddy) => $buddy->whereKey($me->id))))
            ->get()
            ->sortBy(fn (EvacuationPlan $plan): string => ['ended' => 0, 'overdue' => 1, 'due' => 2, 'ok' => 3][$plan->status()].$plan->user->name)
            ->values();

        return view('peeps.index', [
            'plans' => $plans,
            'seesAll' => $seesAll,
            'counts' => $seesAll ? $plans->countBy(fn (EvacuationPlan $plan): string => $plan->status()) : null,
            'unagreed' => $seesAll ? $plans->whereNull('agreed_at')->count() : 0,
            'people' => $me->can('peeps.edit') ? User::whereDoesntHave('evacuationPlan')->orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }

    public function show(EvacuationPlan $plan): View
    {
        $plan->load(['user', 'building', 'buddies', 'author']);
        abort_unless($plan->isVisibleTo(CurrentUser::get()), 404);

        return view('peeps.show', [
            'plan' => $plan,
            'buildings' => Building::orderBy('name')->get(['id', 'name']),
            'people' => CurrentUser::get()->can('peeps.edit') ? User::whereKeyNot($plan->user_id)->orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }

    public function create(Request $request): View
    {
        $person = User::findOrFail((int) $request->query('user_id'));
        if ($person->evacuationPlan()->exists()) {
            abort(409, 'They already have a plan.');
        }

        return view('peeps.create', [
            'plan' => new EvacuationPlan(['user_id' => $person->id, 'needs' => []]),
            'person' => $person,
            'buildings' => Building::orderBy('name')->get(['id', 'name']),
            'people' => User::whereKeyNot($person->id)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(['user_id' => ['required', 'integer', Rule::exists(User::class, 'id'), Rule::unique(EvacuationPlan::class, 'user_id')]], [
            'user_id.unique' => 'They already have a plan.',
        ]);
        $data = $this->validated($request, (int) $request->input('user_id'));

        $plan = EvacuationPlan::create([...$data['plan'], 'user_id' => (int) $request->input('user_id'), 'reviewed_on' => today(), 'author_id' => CurrentUser::get()->id]);
        $plan->buddies()->sync($data['buddies']);

        return redirect()->route('peeps.show', $plan)->with('status', "Plan saved. Go through it with {$plan->user->name} so they can agree it.");
    }

    /**
     * Saving the plan counts as its review. Any change needs agreeing again.
     * The plan stays locked until its buddies are saved too, so it can't be
     * agreed halfway through a change.
     */
    public function update(Request $request, EvacuationPlan $plan): RedirectResponse
    {
        $data = $this->validated($request, $plan->user_id);

        DB::connection($plan->getConnectionName())->transaction(function () use ($plan, $data): void {
            EvacuationPlan::whereKey($plan->id)->lockForUpdate()->first();
            $plan->update([...$data['plan'], 'reviewed_on' => today(), 'agreed_at' => null, 'author_id' => CurrentUser::get()->id]);
            $plan->buddies()->sync($data['buddies']);
        });

        return redirect()->route('peeps.show', $plan)->with('status', "Plan reviewed. {$plan->user->name} needs to agree it again.");
    }

    /**
     * The person confirms they have read the plan and it works for them.
     * The form sends the version they read, which must still be the plan.
     */
    public function agree(Request $request, EvacuationPlan $plan): RedirectResponse
    {
        abort_unless($plan->user_id === CurrentUser::get()->id, 403);
        DB::connection($plan->getConnectionName())->transaction(function () use ($request, $plan): void {
            $current = EvacuationPlan::whereKey($plan->id)->lockForUpdate()->firstOrFail();
            abort_unless($current->agreementVersion() === $request->input('version'), 409, 'Your plan has changed since you opened it; reload the page and read it again.');
            EvacuationPlan::whereKey($plan->id)->whereNull('agreed_at')->update(['agreed_at' => now(), 'updated_at' => now()]);
        });

        return redirect()->route('peeps.show', $plan)->with('status', 'Thanks. Your plan is agreed.');
    }

    public function destroy(EvacuationPlan $plan): RedirectResponse
    {
        $plan->delete();

        return redirect()->route('peeps.index')->with('status', "{$plan->user->name}’s plan removed.");
    }

    /**
     * @return array{plan: array<string, mixed>, buddies: array<int, int>}
     */
    private function validated(Request $request, int $personId): array
    {
        $data = $request->validateWithBag('plan', [
            'building_id' => ['nullable', 'integer', Rule::exists(Building::class, 'id')],
            'location' => ['nullable', 'string', 'max:120'],
            'needs' => ['required', 'array', 'min:1'],
            'needs.*' => ['string', Rule::in(array_keys(EvacuationPlan::NEEDS))],
            'temporary_until' => ['nullable', 'date', 'after:today'],
            'alert' => ['nullable', 'string', 'max:300'],
            'route' => ['required', 'string', 'max:500'],
            'equipment' => ['nullable', 'string', 'max:120'],
            'buddies' => ['nullable', 'array', 'max:'.EvacuationPlan::MAX_BUDDIES],
            'buddies.*' => ['integer', 'distinct', Rule::exists(User::class, 'id'), Rule::notIn([$personId])],
        ], [
            'needs.required' => 'Tick what they need help with.',
            'route.required' => 'Say how they get out: the route, any refuge, and who does what.',
            'temporary_until.after' => 'A temporary plan has to run past today.',
            'buddies.max' => 'Choose up to '.EvacuationPlan::MAX_BUDDIES.' buddies.',
            'buddies.*.not_in' => 'Someone can’t be their own buddy.',
        ]);

        return [
            'plan' => [
                'building_id' => $data['building_id'] ?? null, 'location' => $data['location'] ?? null,
                'needs' => array_values(array_unique($data['needs'])), 'temporary_until' => $data['temporary_until'] ?? null,
                'alert' => $data['alert'] ?? null, 'route' => $data['route'], 'equipment' => $data['equipment'] ?? null,
            ],
            'buddies' => array_map('intval', $data['buddies'] ?? []),
        ];
    }
}
