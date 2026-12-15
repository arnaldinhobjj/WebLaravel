<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\EmergencyContact;
use App\Models\Shift;
use App\Models\User;
use App\Services\OrgChart;
use App\Services\PersonChecks;
use App\Support\CurrentUser;
use App\Support\Like;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The people directory: find a colleague by name, job title or department,
 * and see how to reach them.
 */
class DirectoryController extends Controller
{
    /** People per page. */
    public const PER_PAGE = 48;

    public function index(Request $request): View
    {
        $term = trim((string) $request->string('q'));
        $department = (string) $request->string('department');

        $people = User::active()->with('department')
            ->when($term !== '', function (Builder $query) use ($term): void {
                $like = Like::contains(mb_strtolower($term));
                $query->where(fn (Builder $match) => $match
                    ->whereRaw('lower(name) like ? escape \'!\'', [$like])
                    ->orWhereRaw('lower(username) like ? escape \'!\'', [$like])
                    ->orWhereRaw('lower(email) like ? escape \'!\'', [$like])
                    ->orWhereRaw('lower(job_title) like ? escape \'!\'', [$like]));
            })
            ->when($department === 'none', fn (Builder $query) => $query->whereNull('department_id'))
            ->when(ctype_digit($department), fn (Builder $query) => $query->where('department_id', (int) $department))
            ->orderBy('name')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('directory.index', [
            'people' => $people,
            'departments' => Department::withCount(['users' => fn (Builder $query) => $query->active()])->orderBy('name')->get(),
            'withoutDepartment' => User::active()->whereNull('department_id')->count(),
            'total' => User::active()->count(),
            'term' => $term,
            'department' => $department,
        ]);
    }

    /**
     * Who reports to whom. With ?person=, just that person's part of the
     * chart, with their managers above it.
     */
    public function orgChart(Request $request): View
    {
        $chart = new OrgChart;
        $focus = $request->filled('person') ? User::where('username', (string) $request->string('person'))->first() : null;
        $tree = $chart->tree($focus);

        return view('directory.org-chart', [
            'focus' => $focus,
            'above' => $focus ? array_reverse($chart->chainAbove($focus)) : [],
            'tree' => array_values(array_filter($tree, fn (array $node): bool => $focus !== null || $node['reports'] !== [])),
            'unplaced' => $focus ? [] : array_values(array_map(fn (array $node): User => $node['person'], array_filter($tree, fn (array $node): bool => $node['reports'] === []))),
        ]);
    }

    public function show(User $person): View
    {
        $person->load('department');

        $me = CurrentUser::get();
        $shifts = $me->can('shifts.view')
            ? Shift::where('user_id', $person->id)->where('ends_at', '>', now())->orderBy('starts_at')->limit(1)->get()
            : collect();

        return view('directory.show', [
            'me' => $me,
            'person' => $person,
            'shift' => $shifts->first(),
            'credentials' => $me->can('access.view') || $me->is($person) ? $person->accessCredentials()->with('buildings')->orderByDesc('issued_on')->get() : null,
            'emergencyContacts' => $me->is($person) || $me->can('emergency_contacts.view') ? EmergencyContact::where('user_id', $person->id)->orderBy('position')->get() : null,
            'teams' => $me->can('teams.view') ? $person->teams()->get(['teams.id', 'teams.name']) : collect(),
            'training' => $me->can('training.view') ? TrainingController::latestRecords([$person->id])->sortBy(fn ($record) => mb_strtolower($record->course->name))->values() : null,
            'checks' => (new PersonChecks($person, $me))->rows(),
            'trainingHistory' => $me->can('training.view') ? $person->trainingRecords()->with('course')->orderByDesc('completed_on')->orderByDesc('id')->get() : collect(),
            'colleagues' => $person->department_id === null
                ? collect()
                : User::active()->where('department_id', $person->department_id)->whereKeyNot($person->id)->orderBy('name')->limit(24)->get(),
        ]);
    }
}
