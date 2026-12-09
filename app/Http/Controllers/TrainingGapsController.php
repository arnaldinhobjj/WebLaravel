<?php

namespace App\Http\Controllers;

use App\Models\Team;
use App\Models\TrainingCourse;
use App\Models\TrainingRecord;
use App\Models\User;
use App\Support\Csv;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Training gaps across every team: each person who is missing, or has an
 * expired or expiring certificate for, a course one of their teams requires.
 */
class TrainingGapsController extends Controller
{
    /** @var array<string, string> */
    public const STATES = ['missing' => 'Never done', 'expired' => 'Expired', 'expiring' => 'Expiring soon'];

    public function index(Request $request): View
    {
        [$team, $state] = $this->filters($request);
        $gaps = $this->gaps();

        return view('reports.training-gaps', [
            'gaps' => $this->filtered($gaps, $team, $state),
            'counts' => collect(self::STATES)->map(fn (string $label, string $key): int => $this->filtered($gaps, $team, $key)->count()),
            'teams' => Team::orderBy('name')->get(['id', 'name']),
            'team' => $team,
            'state' => $state,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        [$team, $state] = $this->filters($request);
        $gaps = $this->filtered($this->gaps(), $team, $state);

        return response()->streamDownload(function () use ($gaps) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Name', 'Email', 'Teams', 'Course', 'Gap', 'Last completed', 'Expires'], escape: '');
            foreach ($gaps as $gap) {
                fputcsv($out, array_map(Csv::safe(...), [
                    $gap['person']->name, $gap['person']->email, $gap['teams']->implode(', '), $gap['course']->name, self::STATES[$gap['state']],
                    (string) $gap['record']?->completed_on?->toDateString(), (string) $gap['record']?->expires_on?->toDateString(),
                ]), escape: '');
            }
            fclose($out);
        }, 'training-gaps-'.today()->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Every gap, worst first: never done, then expired, then expiring; by name within each.
     *
     * @return Collection<int, array{person: User, course: TrainingCourse, teams: Collection<int, string>, state: string, record: ?TrainingRecord}>
     */
    private function gaps(): Collection
    {
        $teams = Team::with(['members:id,name,email,username', 'requiredCourses'])->get();
        $latest = TrainingController::latestRecords($teams->flatMap(fn (Team $team) => $team->members->pluck('id'))->unique()->values()->all())
            ->keyBy(fn (TrainingRecord $record): string => "{$record->user_id}-{$record->training_course_id}");

        $gaps = [];
        foreach ($teams as $team) {
            foreach ($team->members as $member) {
                foreach ($team->requiredCourses as $course) {
                    $key = "{$member->id}-{$course->id}";
                    $record = $latest->get($key);
                    $state = $record?->state() ?? 'missing';
                    if ($state === 'valid') {
                        continue;
                    }
                    $gaps[$key] ??= ['person' => $member, 'course' => $course, 'teams' => collect(), 'state' => $state, 'record' => $record, 'team_ids' => []];
                    $gaps[$key]['teams']->push($team->name);
                    $gaps[$key]['team_ids'][] = $team->id;
                }
            }
        }

        $order = array_flip(array_keys(self::STATES));

        return collect($gaps)->sortBy([
            fn (array $a, array $b): int => $order[$a['state']] <=> $order[$b['state']],
            fn (array $a, array $b): int => strcasecmp($a['person']->name, $b['person']->name),
            fn (array $a, array $b): int => strcasecmp($a['course']->name, $b['course']->name),
        ])->values();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $gaps
     * @return Collection<int, array<string, mixed>>
     */
    private function filtered(Collection $gaps, ?int $team, ?string $state): Collection
    {
        return $gaps
            ->when($team !== null, fn (Collection $all) => $all->filter(fn (array $gap): bool => in_array($team, $gap['team_ids'], true)))
            ->when($state !== null, fn (Collection $all) => $all->where('state', $state))
            ->values();
    }

    /**
     * @return array{0: ?int, 1: ?string}
     */
    private function filters(Request $request): array
    {
        $team = $request->integer('team');
        $state = (string) $request->string('state');

        return [$team > 0 ? $team : null, array_key_exists($state, self::STATES) ? $state : null];
    }
}
