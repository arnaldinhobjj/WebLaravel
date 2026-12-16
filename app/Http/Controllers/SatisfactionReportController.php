<?php

namespace App\Http\Controllers;

use App\Models\Ticket;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * How requesters rated resolved tickets: the share rated good, month by
 * month, by assignee and by category, and the latest poor ratings with
 * what the requester said.
 */
class SatisfactionReportController extends Controller
{
    public const PERIODS = [3, 6, 12];

    public function index(Request $request): View
    {
        $months = in_array((int) $request->query('months'), self::PERIODS, true) ? (int) $request->query('months') : 6;
        $from = CarbonImmutable::today()->startOfMonth()->subMonths($months - 1);

        $ratings = Ticket::query()->whereNotNull('satisfaction')->where('rated_at', '>=', $from)
            ->orderBy('rated_at')
            ->get(['id', 'subject', 'category', 'assignee_id', 'satisfaction', 'satisfaction_note', 'rated_at']);
        $names = User::whereKey($ratings->pluck('assignee_id')->filter()->unique()->all())->pluck('name', 'id');

        $byMonth = collect(range(0, $months - 1))->map(function (int $offset) use ($from, $ratings): array {
            $month = $from->addMonths($offset);

            return ['label' => $month->format('M Y')] + self::score($ratings->filter(fn (Ticket $ticket): bool => $ticket->rated_at->isSameMonth($month)));
        });

        return view('reports.satisfaction', [
            'months' => $months,
            'from' => $from,
            'overall' => self::score($ratings),
            'byMonth' => $byMonth,
            'byPerson' => $ratings->groupBy(fn (Ticket $ticket): string => (string) ($ticket->assignee_id ?? ''))
                ->map(fn (Collection $group, string $assignee): array => ['label' => $names[(int) $assignee] ?? 'Unassigned'] + self::score($group))
                ->sortBy([['percent', 'asc'], ['label', 'asc']])->values(),
            'byCategory' => $ratings->groupBy('category')
                ->map(fn (Collection $group, string $category): array => ['label' => Ticket::CATEGORIES[$category] ?? $category] + self::score($group))
                ->sortBy('label')->values(),
            'poor' => $ratings->where('satisfaction', 'poor')->sortByDesc('rated_at')->take(20)->values(),
            'names' => $names,
        ]);
    }

    /**
     * @param  Collection<int, Ticket>  $ratings
     * @return array{count: int, good: int, poor: int, percent: int|null}
     */
    private static function score(Collection $ratings): array
    {
        $good = $ratings->where('satisfaction', 'good')->count();
        $count = $ratings->count();

        return ['count' => $count, 'good' => $good, 'poor' => $count - $good, 'percent' => $count > 0 ? (int) round($good / $count * 100) : null];
    }
}
