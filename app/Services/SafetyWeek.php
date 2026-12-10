<?php

namespace App\Services;

use App\Models\CorrectiveAction;
use App\Models\FireAlarmTest;
use App\Models\FirstAidTreatment;
use App\Models\Incident;
use App\Models\RollCall;
use App\Models\ToolboxTalk;
use App\Models\User;
use App\Models\WorkPermit;
use Carbon\CarbonImmutable;

/**
 * A week of health and safety at a glance, from the registers the person
 * may see: incidents reported, first aid given, fire alarm tests and roll
 * calls, permits to work, toolbox talks, corrective actions and the checks
 * that are overdue now.
 */
class SafetyWeek
{
    /** Who may see each section. Corrective actions use their own gate. */
    public const PERMISSIONS = ['incidents.view', 'first_aid.view', 'fire_safety.view', 'roll_call.view', 'work_permits.view', 'toolbox_talks.view'];

    public readonly CarbonImmutable $start;

    public readonly CarbonImmutable $end;

    /**
     * @param  CarbonImmutable  $day  Any day in the week; weeks run Monday to Sunday.
     */
    public function __construct(private User $me, CarbonImmutable $day)
    {
        $this->start = $day->startOfWeek(CarbonImmutable::MONDAY)->startOfDay();
        $this->end = $this->start->addDays(6)->endOfDay();
    }

    public static function isVisibleTo(User $me): bool
    {
        return collect(self::PERMISSIONS)->contains(fn (string $permission): bool => $me->can($permission)) || $me->can('corrective-actions');
    }

    /**
     * Each section the person may see, with its headline figures (a figure
     * marked bad needs looking at) and what happened.
     *
     * @return list<array{label: string, url: string, figures: list<array{label: string, value: int, bad: bool}>, items: list<array{when: CarbonImmutable, text: string, url: ?string}>}>
     */
    public function sections(): array
    {
        $week = [$this->start, $this->end];
        $sections = [];

        if ($this->me->can('incidents.view')) {
            $incidents = Incident::visibleTo($this->me)->whereBetween('occurred_at', $week)->orderBy('occurred_at')->get();
            $serious = $incidents->whereIn('severity', ['high', 'critical'])->count();
            $sections[] = $this->section('Incidents', route('incidents.index', ['tab' => 'all']), [
                ['Reported', $incidents->count(), false],
                ['High or critical', $serious, $serious > 0],
            ], $incidents->map(fn (Incident $incident): array => $this->item($incident->occurred_at, $incident->title.' · '.Incident::SEVERITIES[$incident->severity], route('incidents.show', $incident)))->all());
        }

        if ($this->me->can('first_aid.view')) {
            $treatments = FirstAidTreatment::whereBetween('occurred_at', $week)->orderBy('occurred_at')->get();
            $serious = $treatments->whereIn('outcome', FirstAidTreatment::SERIOUS)->count();
            $sections[] = $this->section('First aid', route('first-aid.index'), [
                ['Treated', $treatments->count(), false],
                ['Went to hospital or needed an ambulance', $serious, $serious > 0],
            ], $treatments->map(fn (FirstAidTreatment $treatment): array => $this->item($treatment->occurred_at, collect([$treatment->injury, $treatment->location, FirstAidTreatment::OUTCOMES[$treatment->outcome] ?? null])->filter()->implode(' · '), null))->all());
        }

        if ($this->me->can('fire_safety.view')) {
            $tests = FireAlarmTest::with('callPoint')->whereBetween('tested_at', $week)->orderBy('tested_at')->get();
            $failed = $tests->where('passed', false);
            $sections[] = $this->section('Fire alarm tests', route('fire-safety.index'), [
                ['Call points tested', $tests->count(), $tests->isEmpty()],
                ['Failed', $failed->count(), $failed->isNotEmpty()],
            ], $failed->map(fn (FireAlarmTest $test): array => $this->item($test->tested_at, 'Failed: '.($test->callPoint?->label() ?? 'a call point since removed').($test->note ? ' · '.$test->note : ''), null))->values()->all());
        }

        if ($this->me->can('roll_call.view')) {
            $rollCalls = RollCall::whereBetween('started_at', $week)->withCount(['entries as missing_count' => fn ($query) => $query->whereNull('status')])->orderBy('started_at')->get();
            $sections[] = $this->section('Fire roll calls', route('roll-call.index'), [
                ['Taken', $rollCalls->count(), false],
                ['Not accounted for at the end', (int) $rollCalls->whereNotNull('finished_at')->sum('missing_count'), $rollCalls->whereNotNull('finished_at')->sum('missing_count') > 0],
            ], $rollCalls->map(fn (RollCall $rollCall): array => $this->item($rollCall->started_at, RollCall::KINDS[$rollCall->kind].', '.($rollCall->isOpen() ? 'still running' : "took {$rollCall->minutes()} min").($rollCall->missing_count > 0 ? ", {$rollCall->missing_count} not accounted for" : ''), route('roll-call.show', $rollCall)))->all());
        }

        if ($this->me->can('work_permits.view')) {
            $permits = WorkPermit::whereIn('status', ['approved', 'closed'])->where('starts_at', '<=', $this->end)->where('ends_at', '>=', $this->start)->orderBy('starts_at')->get();
            $sections[] = $this->section('Permits to work', route('permits.index', ['tab' => 'all']), [
                ['In force during the week', $permits->count(), false],
            ], $permits->map(fn (WorkPermit $permit): array => $this->item($permit->starts_at, (WorkPermit::TYPES[$permit->type]['label'] ?? $permit->type).': '.$permit->title, route('permits.show', $permit)))->all());
        }

        if ($this->me->can('toolbox_talks.view')) {
            $talks = ToolboxTalk::whereBetween('given_on', [$this->start->toDateString(), $this->end->toDateString()])->withCount('attendees')->orderBy('given_on')->get();
            $sections[] = $this->section('Toolbox talks', route('toolbox-talks.index'), [
                ['Given', $talks->count(), false],
                ['People who attended', (int) $talks->sum('attendees_count'), false],
            ], $talks->map(fn (ToolboxTalk $talk): array => $this->item($talk->given_on->toImmutable(), $talk->topic, route('toolbox-talks.show', $talk)))->all());
        }

        if ($this->me->can('corrective-actions')) {
            $actions = CorrectiveAction::visibleTo($this->me);
            $overdue = $actions->clone()->whereNull('done_at')->where('due_on', '<', today()->toDateString())->count();
            $sections[] = $this->section('Corrective actions', route('corrective-actions.index', ['tab' => 'overdue']), [
                ['Raised', $actions->clone()->whereBetween('created_at', $week)->count(), false],
                ['Done', $actions->clone()->whereBetween('done_at', $week)->count(), false],
                ['Overdue now', $overdue, $overdue > 0],
            ], []);
        }

        return $sections;
    }

    /**
     * The figures worth a mention in one line, for the weekly bell: those
     * above nought and those that need looking at.
     */
    public function summary(): string
    {
        $parts = collect($this->sections())
            ->map(fn (array $section): array => [$section['label'], collect($section['figures'])->filter(fn (array $figure): bool => $figure['value'] > 0 || $figure['bad'])])
            ->filter(fn (array $section): bool => $section[1]->isNotEmpty())
            ->map(fn (array $section): string => $section[0].': '.$section[1]->map(fn (array $figure): string => mb_strtolower($figure['label']).' '.$figure['value'])->implode(', '));

        return $parts->isEmpty() ? 'A quiet week: nothing to report.' : $parts->implode('. ').'.';
    }

    /**
     * @param  list<array{0: string, 1: int, 2: bool}>  $figures
     * @param  list<array{when: CarbonImmutable, text: string, url: ?string}>  $items
     * @return array{label: string, url: string, figures: list<array{label: string, value: int, bad: bool}>, items: list<array{when: CarbonImmutable, text: string, url: ?string}>}
     */
    private function section(string $label, string $url, array $figures, array $items): array
    {
        return [
            'label' => $label,
            'url' => $url,
            'figures' => array_map(fn (array $figure): array => ['label' => $figure[0], 'value' => $figure[1], 'bad' => $figure[2]], $figures),
            'items' => $items,
        ];
    }

    /**
     * @return array{when: CarbonImmutable, text: string, url: ?string}
     */
    private function item(mixed $when, string $text, ?string $url): array
    {
        return ['when' => CarbonImmutable::parse($when), 'text' => $text, 'url' => $url];
    }
}
