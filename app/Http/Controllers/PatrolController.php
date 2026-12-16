<?php

namespace App\Http\Controllers;

use App\Models\Building;
use App\Models\Patrol;
use App\Models\PatrolCheckpoint;
use App\Models\PatrolRoute;
use App\Support\CurrentUser;
use App\Support\Geo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Security patrols: routes of checkpoints, walking a patrol and ticking each
 * checkpoint with what was found, and the history of missed checkpoints.
 */
class PatrolController extends Controller
{
    /** The most checkpoints a route can have. */
    public const MAX_CHECKPOINTS = 60;

    /** Finished patrols listed on the patrols page. */
    public const RECENT = 20;

    public function index(): View
    {
        return view('patrols.index', [
            'routes' => PatrolRoute::with(['lastPatrol.user', 'building'])->withCount('checkpoints')->orderBy('name')->get(),
            'walking' => Patrol::with(['route', 'user'])->whereNull('finished_at')->orderBy('started_at')->get(),
            'recent' => Patrol::with(['route', 'user'])->whereNotNull('finished_at')->orderByDesc('finished_at')->orderByDesc('id')->limit(self::RECENT)->get(),
        ]);
    }

    public function createRoute(): View
    {
        return view('patrols.route-form', ['patrolRoute' => new PatrolRoute, 'buildings' => Building::orderBy('name')->get(['id', 'name', 'code'])]);
    }

    public function storeRoute(Request $request): RedirectResponse
    {
        [$data, $names] = $this->validateRoute($request);

        $patrolRoute = PatrolRoute::create($data);
        $patrolRoute->syncCheckpoints($names);

        return redirect()->route('patrols.routes.show', $patrolRoute)->with('status', "Added the route {$patrolRoute->name}.");
    }

    public function showRoute(PatrolRoute $patrolRoute): View
    {
        return view('patrols.route', [
            'patrolRoute' => $patrolRoute->load(['checkpoints', 'building', 'lastPatrol']),
            'patrols' => $patrolRoute->patrols()->with('user')->orderByDesc('started_at')->orderByDesc('id')->limit(50)->get(),
        ]);
    }

    public function editRoute(PatrolRoute $patrolRoute): View
    {
        return view('patrols.route-form', ['patrolRoute' => $patrolRoute->load('checkpoints'), 'buildings' => Building::orderBy('name')->get(['id', 'name', 'code'])]);
    }

    public function updateRoute(Request $request, PatrolRoute $patrolRoute): RedirectResponse
    {
        [$data, $names] = $this->validateRoute($request, $patrolRoute);

        $patrolRoute->update($data);
        $patrolRoute->syncCheckpoints($names);

        return redirect()->route('patrols.routes.show', $patrolRoute)->with('status', 'Saved.');
    }

    public function destroyRoute(PatrolRoute $patrolRoute): RedirectResponse
    {
        $patrolRoute->delete();

        return redirect()->route('patrols.index')->with('status', "Removed the route {$patrolRoute->name} and its history.");
    }

    /**
     * Starts walking the route, or carries on with your patrol of it that isn't finished.
     */
    public function start(PatrolRoute $patrolRoute): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_if($patrolRoute->checkpoints()->doesntExist(), 422, 'This route has no checkpoints.');

        $patrol = $patrolRoute->patrols()->whereNull('finished_at')->where('user_id', $me->id)->first()
            ?? $patrolRoute->patrols()->create(['user_id' => $me->id, 'started_at' => now()]);

        return redirect()->route('patrols.show', $patrol);
    }

    public function show(Patrol $patrol): View
    {
        $me = CurrentUser::get();
        $patrol->load(['route.checkpoints', 'route.building', 'user', 'checks']);

        return view('patrols.show', [
            'patrol' => $patrol,
            'checks' => $patrol->checks->keyBy('patrol_checkpoint_id'),
            'canWalk' => $patrol->canBeWalkedBy($me),
        ]);
    }

    /**
     * Ticks a checkpoint, with a note and whether something was wrong.
     */
    public function check(Request $request, Patrol $patrol): RedirectResponse
    {
        abort_unless($patrol->canBeWalkedBy(CurrentUser::get()), 403);

        $data = $request->validate([
            'checkpoint_id' => ['required', 'integer'],
            'note' => ['nullable', 'string', 'max:500'],
            'problem' => ['nullable', 'boolean'],
        ]);
        $position = Geo::fromRequest($request);

        $checkpoint = PatrolCheckpoint::where('patrol_route_id', $patrol->patrol_route_id)->find($data['checkpoint_id']);
        abort_if($checkpoint === null, 404);

        if ($patrol->checks()->where('patrol_checkpoint_id', $checkpoint->id)->exists()) {
            throw ValidationException::withMessages(['checkpoint_id' => "{$checkpoint->name} is already checked."]);
        }
        if (($data['problem'] ?? false) && trim((string) ($data['note'] ?? '')) === '') {
            throw ValidationException::withMessages(["note.{$checkpoint->id}" => 'Say what was wrong.']);
        }

        $patrol->checks()->create([
            'patrol_checkpoint_id' => $checkpoint->id,
            'checkpoint_name' => $checkpoint->name,
            'checked_at' => now(),
            'note' => $data['note'] ?? null,
            'problem' => (bool) ($data['problem'] ?? false),
        ] + $position);

        return redirect()->to(route('patrols.show', $patrol).'#checkpoint-'.$checkpoint->id);
    }

    public function finish(Patrol $patrol): RedirectResponse
    {
        abort_unless($patrol->canBeWalkedBy(CurrentUser::get()), 403);

        $patrol->finish();
        $message = 'Patrol finished.'
            .($patrol->missed_count > 0 ? " {$patrol->missed_count} ".str('checkpoint')->plural($patrol->missed_count).' missed.' : ' Every checkpoint checked.')
            .($patrol->problem_count > 0 ? " {$patrol->problem_count} ".str('problem')->plural($patrol->problem_count).' found.' : '');

        return redirect()->route('patrols.show', $patrol)->with('status', $message);
    }

    /**
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private function validateRoute(Request $request, ?PatrolRoute $patrolRoute = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique(PatrolRoute::class, 'name')->ignore($patrolRoute)],
            'description' => ['nullable', 'string', 'max:255'],
            'building_id' => ['nullable', 'integer', Rule::exists(Building::class, 'id')],
            'every_hours' => ['nullable', 'integer', 'min:1', 'max:720'],
            'checkpoints' => ['required', 'string', 'max:10000'],
        ]);

        $names = collect(preg_split('/\R/', $data['checkpoints']))
            ->map(fn (string $line): string => mb_substr(trim(ltrim(trim($line), '-*• ')), 0, 120))
            ->filter(fn (string $line): bool => $line !== '')
            ->unique(fn (string $name): string => mb_strtolower($name))
            ->values();

        if ($names->isEmpty()) {
            throw ValidationException::withMessages(['checkpoints' => 'Add at least one checkpoint.']);
        }
        if ($names->count() > self::MAX_CHECKPOINTS) {
            throw ValidationException::withMessages(['checkpoints' => 'A route can have at most '.self::MAX_CHECKPOINTS.' checkpoints.']);
        }

        unset($data['checkpoints']);

        return [$data, $names->all()];
    }
}
