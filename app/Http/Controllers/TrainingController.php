<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\SafetyRole;
use App\Models\TrainingCourse;
use App\Models\TrainingRecord;
use App\Models\TrainingRequest;
use App\Models\User;
use App\Support\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The training matrix: people down the side, courses across, and whether
 * each person's latest completion is valid, running out or expired.
 */
class TrainingController extends Controller
{
    /** People per page of the matrix. */
    public const PER_PAGE = 50;

    public function index(Request $request): View
    {
        $me = CurrentUser::get();
        $department = (string) $request->string('department');
        $problemsOnly = $request->boolean('problems');
        $courses = TrainingCourse::orderBy('name')->get();
        $latest = self::latestRecords();

        $problemIds = $latest->filter(fn (TrainingRecord $record): bool => $record->state() !== 'valid')->pluck('user_id')->unique()->values();

        $people = User::with('department')
            ->when(ctype_digit($department), fn (Builder $query) => $query->where('department_id', (int) $department))
            ->when($problemsOnly, fn (Builder $query) => $query->whereKey($problemIds->all()))
            ->orderBy('name')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $states = $latest->countBy(fn (TrainingRecord $record): string => $record->state());

        return view('training.index', [
            'me' => $me,
            'courses' => $courses,
            'people' => $people,
            'latest' => $latest->keyBy(fn (TrainingRecord $record): string => "{$record->user_id}-{$record->training_course_id}"),
            'departments' => Department::orderBy('name')->get(['id', 'name']),
            'department' => $department,
            'problemsOnly' => $problemsOnly,
            'expiredCount' => $states['expired'] ?? 0,
            'expiringCount' => $states['expiring'] ?? 0,
            'everyone' => User::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function storeCourse(Request $request): RedirectResponse
    {
        $course = TrainingCourse::create($request->validate($this->courseRules()));

        return redirect()->route('training.index')->with('status', "Added the course {$course->name}.");
    }

    /**
     * Renames a course or changes how long it stays valid. Completions already
     * recorded keep the expiry they were given.
     */
    public function updateCourse(Request $request, TrainingCourse $course): RedirectResponse
    {
        $course->update($request->validate($this->courseRules($course)));

        return redirect()->route('training.index')->with('status', "Saved {$course->name}.");
    }

    /**
     * Deletes a course and its records. Refused while a safety role needs
     * the certificate or a training request for it is still open, so cover
     * and bookings never silently lose their course; closed requests keep
     * the course name.
     */
    public function destroyCourse(TrainingCourse $course): RedirectResponse
    {
        // The course stays locked from the checks to the delete, so a safety
        // role or training request pointing at it can't be saved in between.
        $refused = DB::connection($course->getConnectionName())->transaction(function () use ($course): ?string {
            TrainingCourse::whereKey($course->id)->lockForUpdate()->first();
            $roles = SafetyRole::where('training_course_id', $course->id)->orderBy('name')->pluck('name');
            if ($roles->isNotEmpty()) {
                return "{$course->name} is the certificate for ".$roles->implode(', ').'. Change those safety roles first.';
            }
            $open = TrainingRequest::where('training_course_id', $course->id)->whereIn('status', TrainingRequest::OPEN)->count();
            if ($open > 0) {
                return "{$open} open training ".str('request')->plural($open)." for {$course->name}. Decide, book or cancel them first.";
            }

            TrainingRequest::where('training_course_id', $course->id)->whereNull('title')->update(['title' => $course->name]);
            $course->delete();

            return null;
        });

        return $refused !== null
            ? back()->withErrors(['course' => $refused])
            : redirect()->route('training.index')->with('status', "Deleted the course {$course->name} and its records.");
    }

    /**
     * Records that one or more people completed a course on a day, for
     * example everyone who attended a session.
     */
    public function storeRecord(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'training_course_id' => ['required', 'integer', Rule::exists(TrainingCourse::class, 'id')],
            'user_ids' => ['required', 'array', 'min:1', 'max:200'],
            'user_ids.*' => ['integer', 'distinct', Rule::exists(User::class, 'id')],
            'completed_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after:'.today()->subYears(50)->toDateString()],
            'note' => ['nullable', 'string', 'max:200'],
        ], ['user_ids.required' => 'Tick at least one person.']);

        $course = TrainingCourse::findOrFail($data['training_course_id']);
        $completedOn = Carbon::createFromFormat('!Y-m-d', $data['completed_on']);
        $me = CurrentUser::get();

        foreach ($data['user_ids'] as $userId) {
            TrainingRecord::create([
                'user_id' => $userId,
                'training_course_id' => $course->id,
                'completed_on' => $completedOn,
                'expires_on' => $course->expiryFor($completedOn),
                'note' => $data['note'] ?? null,
                'recorded_by_id' => $me->id,
            ]);
        }

        $count = count($data['user_ids']);

        return back()->with('status', "Recorded {$course->name} for {$count} ".str('person')->plural($count).'.');
    }

    public function destroyRecord(TrainingRecord $record): RedirectResponse
    {
        $record->delete();

        return back()->with('status', 'Removed the training record.');
    }

    /**
     * Each person's latest completion of each course (by date, then the
     * newest record on the same day).
     *
     * @param  list<int>|null  $userIds
     * @return Collection<int, TrainingRecord>
     */
    public static function latestRecords(?array $userIds = null): Collection
    {
        return TrainingRecord::with('course')
            ->when($userIds !== null, fn (Builder $query) => $query->whereIn('user_id', $userIds))
            ->orderBy('completed_on')->orderBy('id')
            ->get()
            ->keyBy(fn (TrainingRecord $record): string => "{$record->user_id}-{$record->training_course_id}")
            ->values();
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function courseRules(?TrainingCourse $course = null): array
    {
        return [
            'name' => ['required', 'string', 'max:120', Rule::unique(TrainingCourse::class, 'name')->ignore($course)],
            'description' => ['nullable', 'string', 'max:500'],
            'valid_for_months' => ['nullable', 'integer', 'min:1', 'max:240'],
        ];
    }
}
