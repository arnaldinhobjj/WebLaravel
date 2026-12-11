<?php

namespace App\Services;

use App\Models\LeaveRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Sickness absence over a rolling year from approved sick leave, and the
 * Bradford factor (spells² × days), which weighs many short absences more
 * heavily than one long one.
 */
class SicknessAbsence
{
    /** How far back the record looks, in weeks. */
    public const WEEKS = 52;

    /** Bradford scores at which each stage starts. @var array<string, array{from: int, label: string}> */
    public const BANDS = [
        'formal' => ['from' => 400, 'label' => 'Formal review'],
        'review' => ['from' => 125, 'label' => 'First review'],
        'chat' => ['from' => 50, 'label' => 'Informal chat'],
        'none' => ['from' => 0, 'label' => 'No action'],
    ];

    /**
     * Each person's sickness over the WEEKS up to $asOf: their spells (back-to-back
     * sick leave counts as one spell, weekends in between included), days and score.
     *
     * @param  Collection<int, User>  $people
     * @return Collection<int, array{user: User, spells: list<array{from: CarbonImmutable, to: CarbonImmutable, days: int}>, spellCount: int, days: int, score: int, band: string}>
     */
    public static function forPeople(Collection $people, ?CarbonImmutable $asOf = null): Collection
    {
        $to = $asOf ?? CarbonImmutable::today();
        $from = $to->subWeeks(self::WEEKS)->addDay();
        $leave = LeaveRequest::approvedBetween($from, $to)->where('type', 'sick')->whereIn('user_id', $people->pluck('id'))
            ->orderBy('starts_on')->get()->groupBy('user_id');

        return $people->mapWithKeys(function (User $person) use ($leave, $from, $to): array {
            $spells = [];
            foreach ($leave->get($person->id, collect()) as $request) {
                $start = CarbonImmutable::parse($request->starts_on)->max($from);
                $end = CarbonImmutable::parse($request->ends_on)->min($to);
                $days = LeaveRequest::workingDays($start, $end);
                $last = array_key_last($spells);
                if ($last !== null && $start->lte(self::nextWorkingDay($spells[$last]['to']))) {
                    $spells[$last]['to'] = $end->max($spells[$last]['to']);
                    $spells[$last]['days'] += $days;
                } else {
                    $spells[] = ['from' => $start, 'to' => $end, 'days' => $days];
                }
            }

            $days = array_sum(array_column($spells, 'days'));
            $score = count($spells) ** 2 * $days;

            return [$person->id => ['user' => $person, 'spells' => $spells, 'spellCount' => count($spells), 'days' => $days, 'score' => $score, 'band' => self::band($score)]];
        });
    }

    public static function band(int $score): string
    {
        foreach (self::BANDS as $key => $band) {
            if ($score >= $band['from']) {
                return $key;
            }
        }

        return 'none';
    }

    private static function nextWorkingDay(CarbonImmutable $day): CarbonImmutable
    {
        $next = $day->addDay();
        while ($next->isWeekend()) {
            $next = $next->addDay();
        }

        return $next;
    }
}
