<?php

namespace App\Http\Controllers;

use App\Models\Shift;
use App\Models\Team;
use App\Models\TrainingCourse;
use App\Models\TrainingRecord;
use App\Models\User;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Teams across departments: who is in them, who is on shift now, and which
 * members are missing training the team needs.
 */
class TeamController extends Controller
{
    /** The most members a team can have. */
    public const MAX_MEMBERS = 200;

    public function index(): View
    {
        $teams = Team::with(['lead', 'members:id', 'requiredCourses:id'])->orderBy('name')->get();
        $onShift = Shift::happeningNow()->pluck('user_id')->unique();
        $latest = $this->latestByPersonAndCourse($teams->flatMap(fn (Team $team) => $team->members->pluck('id'))->unique()->values()->all());

        return view('teams.index', [
            'teams' => $teams,
            'onShift' => $teams->mapWithKeys(fn (Team $team): array => [$team->id => $team->members->pluck('id')->intersect($onShift)->count()]),
            'gaps' => $teams->mapWithKeys(fn (Team $team): array => [$team->id => $this->gapCount($team, $latest)]),
        ]);
    }

    public function show(Team $team): View
    {
        $me = CurrentUser::get();
        $team->load(['lead', 'members.department', 'requiredCourses']);

        return view('teams.show', [
            'team' => $team,
            'me' => $me,
            'onShift' => $me->can('shifts.view') ? Shift::happeningNow()->whereIn('user_id', $team->members->pluck('id'))->get()->keyBy('user_id') : null,
            'latest' => $me->can('training.view') ? $this->latestByPersonAndCourse($team->members->pluck('id')->all()) : null,
            'gaps' => $this->gapCount($team, $this->latestByPersonAndCourse($team->members->pluck('id')->all())),
            'canManage' => $team->canBeManagedBy($me),
        ]);
    }

    public function create(): View
    {
        return view('teams.form', $this->formData(new Team));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->rules() + $this->memberRules());

        $team = Team::create(collect($data)->only(['name', 'description', 'lead_id'])->all());
        $team->members()->sync($this->memberIds($data));
        $team->requiredCourses()->sync($data['course_ids'] ?? []);

        return redirect()->route('teams.show', $team)->with('status', "Created the team {$team->name}.");
    }

    public function edit(Team $team): View
    {
        abort_unless($team->canBeManagedBy(CurrentUser::get()), 403);

        return view('teams.form', $this->formData($team->load(['members:id', 'requiredCourses:id'])));
    }

    /**
     * People who edit teams change everything; a team's lead changes its members.
     */
    public function update(Request $request, Team $team): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($team->canBeManagedBy($me), 403);

        if ($me->hasPermission('teams.edit')) {
            $data = $request->validate($this->rules($team) + $this->memberRules());
            $team->update(collect($data)->only(['name', 'description', 'lead_id'])->all());
            $team->requiredCourses()->sync($data['course_ids'] ?? []);
        } else {
            $data = $request->validate($this->memberRules());
        }
        $team->members()->sync($this->memberIds($data, $team));

        return redirect()->route('teams.show', $team)->with('status', 'Saved.');
    }

    public function destroy(Team $team): RedirectResponse
    {
        $team->delete();

        return redirect()->route('teams.index')->with('status', "Deleted the team {$team->name}.");
    }

    /**
     * Members who have no valid completion of a course the team needs, counted per person and course.
     *
     * @param  Collection<string, TrainingRecord>  $latest
     */
    private function gapCount(Team $team, Collection $latest): int
    {
        $gaps = 0;
        foreach ($team->members as $member) {
            foreach ($team->requiredCourses as $course) {
                $record = $latest->get("{$member->id}-{$course->id}");
                if ($record === null || $record->state() === 'expired') {
                    $gaps++;
                }
            }
        }

        return $gaps;
    }

    /**
     * @param  list<int>  $userIds
     * @return Collection<string, TrainingRecord>
     */
    private function latestByPersonAndCourse(array $userIds): Collection
    {
        return TrainingController::latestRecords($userIds)->keyBy(fn (TrainingRecord $record): string => "{$record->user_id}-{$record->training_course_id}");
    }

    /**
     * The ticked members, always including the lead.
     *
     * @param  array<string, mixed>  $data
     * @return list<int>
     */
    private function memberIds(array $data, ?Team $team = null): array
    {
        $leadId = $data['lead_id'] ?? $team?->lead_id;

        return collect($data['member_ids'] ?? [])->map(fn ($id): int => (int) $id)->when($leadId, fn (Collection $ids) => $ids->push((int) $leadId))->unique()->values()->all();
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function rules(?Team $team = null): array
    {
        return [
            'name' => ['required', 'string', 'max:80', Rule::unique(Team::class, 'name')->ignore($team)],
            'description' => ['nullable', 'string', 'max:255'],
            'lead_id' => ['nullable', 'integer', Rule::exists(User::class, 'id')],
            'course_ids' => ['nullable', 'array', 'max:50'],
            'course_ids.*' => ['integer', 'distinct', Rule::exists(TrainingCourse::class, 'id')],
        ];
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function memberRules(): array
    {
        return [
            'member_ids' => ['nullable', 'array', 'max:'.self::MAX_MEMBERS],
            'member_ids.*' => ['integer', 'distinct', Rule::exists(User::class, 'id')],
        ];
    }

    /**
     * @return array{team: Team, people: Collection<int, User>, courses: Collection<int, TrainingCourse>, canEditAll: bool}
     */
    private function formData(Team $team): array
    {
        return [
            'team' => $team,
            'people' => User::with('department:id,name')->orderBy('name')->get(['id', 'name', 'department_id']),
            'courses' => TrainingCourse::orderBy('name')->get(['id', 'name']),
            'canEditAll' => CurrentUser::get()->hasPermission('teams.edit') || ! $team->exists,
        ];
    }
}
