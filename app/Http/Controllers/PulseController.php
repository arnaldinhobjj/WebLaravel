<?php

namespace App\Http\Controllers;

use App\Models\PulseAnswer;
use App\Models\PulseSubmission;
use App\Support\CurrentUser;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The weekly pulse: everyone says how their week went, anonymously, once a
 * week; those who look after people see the results week by week.
 */
class PulseController extends Controller
{
    public function index(Request $request): View
    {
        $me = CurrentUser::get();
        $week = PulseAnswer::currentWeek();

        $data = [
            'week' => $week,
            'answered' => PulseSubmission::where('user_id', $me->id)->whereDate('week_start', $week)->exists(),
        ];

        if ($me->can('pulse.results')) {
            $weeks = $this->weeks($week);
            $chosen = $weeks->firstWhere('start', $this->chosenWeek($request, $weeks));
            $data += [
                'weeks' => $weeks,
                'chosen' => $chosen,
                'comments' => $chosen && $chosen['shown']
                    ? PulseAnswer::whereDate('week_start', $chosen['start'])->whereNotNull('comment')
                        ->orderBy('score')->orderBy('comment')->get(['score', 'comment'])
                    : collect(),
            ];
        }

        return view('pulse.index', $data);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'score' => ['required', 'integer', Rule::in(array_keys(PulseAnswer::SCORES))],
            'comment' => ['nullable', 'string', 'max:500'],
        ], ['score.required' => 'Pick how your week went.']);

        $week = PulseAnswer::currentWeek()->toDateString();
        $connection = (new PulseAnswer)->getConnectionName();

        try {
            DB::connection($connection)->transaction(function () use ($data, $week): void {
                PulseSubmission::create(['user_id' => CurrentUser::get()->id, 'week_start' => $week]);
                PulseAnswer::create(['week_start' => $week, 'score' => (int) $data['score'], 'comment' => $data['comment'] ?? null]);
            });
        } catch (UniqueConstraintViolationException) {
            return redirect()->route('pulse.index')->with('status', 'You’ve already answered this week. Thanks!');
        }

        return redirect()->route('pulse.index')->with('status', 'Thanks. Your answer is in, with no name on it.');
    }

    /**
     * The last few weeks, newest first, with how many answered, the average
     * and the spread of scores. Scores stay hidden for weeks with too few
     * answers, and for the current week until it ends, so comparing the
     * results before and after one answer can't reveal it.
     *
     * @return Collection<int, array{start: string, label: string, count: int, open: bool, shown: bool, average: ?float, spread: array<int, int>}>
     */
    private function weeks(CarbonImmutable $current): Collection
    {
        $first = $current->subWeeks(PulseAnswer::WEEKS_SHOWN - 1);
        $answers = PulseAnswer::whereDate('week_start', '>=', $first)->get(['week_start', 'score'])
            ->groupBy(fn (PulseAnswer $answer): string => $answer->week_start->toDateString());

        return collect(range(0, PulseAnswer::WEEKS_SHOWN - 1))->map(function (int $ago) use ($current, $answers): array {
            $start = $current->subWeeks($ago);
            $scores = ($answers->get($start->toDateString()) ?? collect())->pluck('score');
            $open = $ago === 0;
            $shown = ! $open && $scores->count() >= PulseAnswer::MIN_TO_SHOW;

            return [
                'start' => $start->toDateString(),
                'label' => $start->format('j M'),
                'count' => $scores->count(),
                'open' => $open,
                'shown' => $shown,
                'average' => $shown ? round((float) $scores->avg(), 1) : null,
                'spread' => $shown ? collect(PulseAnswer::SCORES)->keys()->mapWithKeys(fn (int $score): array => [$score => $scores->filter(fn (int $given): bool => $given === $score)->count()])->all() : [],
            ];
        });
    }

    /**
     * The week whose comments to show: the one asked for if it has enough
     * answers, else the newest week that has.
     *
     * @param  Collection<int, array{start: string, shown: bool}>  $weeks
     */
    private function chosenWeek(Request $request, Collection $weeks): ?string
    {
        $asked = (string) $request->string('week');
        if ($weeks->where('shown', true)->contains('start', $asked)) {
            return $asked;
        }

        return $weeks->firstWhere('shown', true)['start'] ?? null;
    }
}
