<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\User;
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

        $people = User::with('department')
            ->when($term !== '', function (Builder $query) use ($term): void {
                $like = '%'.mb_strtolower($term).'%';
                $query->where(fn (Builder $match) => $match
                    ->whereRaw('lower(name) like ?', [$like])
                    ->orWhereRaw('lower(username) like ?', [$like])
                    ->orWhereRaw('lower(email) like ?', [$like])
                    ->orWhereRaw('lower(job_title) like ?', [$like]));
            })
            ->when($department === 'none', fn (Builder $query) => $query->whereNull('department_id'))
            ->when(ctype_digit($department), fn (Builder $query) => $query->where('department_id', (int) $department))
            ->orderBy('name')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('directory.index', [
            'people' => $people,
            'departments' => Department::withCount('users')->orderBy('name')->get(),
            'withoutDepartment' => User::whereNull('department_id')->count(),
            'total' => User::count(),
            'term' => $term,
            'department' => $department,
        ]);
    }

    public function show(User $person): View
    {
        $person->load('department');

        return view('directory.show', [
            'person' => $person,
            'colleagues' => $person->department_id === null
                ? collect()
                : User::where('department_id', $person->department_id)->whereKeyNot($person->id)->orderBy('name')->limit(24)->get(),
        ]);
    }
}
