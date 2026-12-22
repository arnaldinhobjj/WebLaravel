<?php

namespace App\Services;

use App\Enums\DashboardWidgetType;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Enums\WidgetScope;
use App\Http\Controllers\WhereaboutsController;
use App\Models\AccessReview;
use App\Models\AsbestosItem;
use App\Models\BackupJob;
use App\Models\BuildingCertificate;
use App\Models\CardTransaction;
use App\Models\CompanyCard;
use App\Models\ContinuityPlan;
use App\Models\CorrectiveAction;
use App\Models\DashboardWidget;
use App\Models\Defibrillator;
use App\Models\DeskBooking;
use App\Models\EmergencyLight;
use App\Models\EvacuationPlan;
use App\Models\EvChargerBooking;
use App\Models\EventSignup;
use App\Models\FgasUnit;
use App\Models\FireDoor;
use App\Models\FireExtinguisher;
use App\Models\FireRiskAssessment;
use App\Models\FirstAidTreatment;
use App\Models\Forklift;
use App\Models\ForkliftOperator;
use App\Models\Fridge;
use App\Models\Incident;
use App\Models\Inspection;
use App\Models\KeyIssue;
use App\Models\Ladder;
use App\Models\LegalRequirement;
use App\Models\LevSystem;
use App\Models\LiftingEquipment;
use App\Models\MaintenanceLog;
use App\Models\MaintenanceTask;
use App\Models\OnCallWeek;
use App\Models\Parcel;
use App\Models\PatAppliance;
use App\Models\PolicyDocument;
use App\Models\PressureSystem;
use App\Models\RackingRun;
use App\Models\RetentionRule;
use App\Models\RoomBooking;
use App\Models\SafetyStation;
use App\Models\Shift;
use App\Models\StockBatch;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\User;
use App\Models\VehicleBooking;
use App\Models\WorkPermit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Works out what each dashboard widget shows for the person looking at it.
 *
 * Every ticket query starts from Ticket::visibleTo(), so a shared dashboard
 * never shows anyone tickets they couldn't open themselves. "Just mine"
 * widgets count the viewer's own tickets, whoever made the dashboard. Table
 * widgets are worked out by their table (App\Services\DashboardTables), also
 * for the viewer.
 */
class DashboardWidgets
{
    private const LIST_LIMIT = 8;

    private const TREND_DAYS = 14;

    /** How far ahead "due soon" reaches on Checks due for registers without their own window. */
    private const SOON_DAYS = 30;

    public function __construct(private User $viewer) {}

    /**
     * @return array<string, mixed>
     */
    public function dataFor(DashboardWidget $widget): array
    {
        if ($widget->type === DashboardWidgetType::Table) {
            return $widget->tableSource()?->table($this->viewer, (array) $widget->settings)
                ?? ['denied' => 'This table is no longer available.'];
        }

        if ($widget->type === DashboardWidgetType::MyDay) {
            return $this->myDay();
        }

        if ($widget->type === DashboardWidgetType::WhosIn) {
            return $this->viewer->can('whereabouts.view') ? $this->whosIn() : ['denied' => 'You don’t have access to the in/out board.'];
        }

        if ($widget->type === DashboardWidgetType::Anniversaries) {
            return $this->viewer->can('directory.view') ? ['people' => $this->anniversaries()] : ['denied' => 'You don’t have access to the people directory.'];
        }

        if ($widget->type === DashboardWidgetType::ExpiringSoon) {
            if (! $this->viewer->can('expiring-soon')) {
                return ['denied' => 'You don’t have access to any of the registers with end dates.'];
            }
            $items = (new ExpiringSoon($this->viewer))->items(DashboardWidgetType::EXPIRING_DAYS);

            return ['items' => $items->take(DashboardWidgetType::EXPIRING_ROWS)->all(), 'total' => $items->count()];
        }

        if ($widget->type === DashboardWidgetType::MonthlyTrends) {
            $series = $this->monthlyTrends();

            return $series === [] ? ['denied' => DashboardWidgetType::TREND_DENIED] : ['series' => $series];
        }

        if ($widget->type === DashboardWidgetType::ChecksDue) {
            $rows = $this->checksDue();

            return $rows === [] ? ['denied' => 'You don’t have access to any of the safety registers.'] : ['rows' => $rows];
        }

        if (! $this->viewer->can('tickets.view')) {
            return ['denied' => 'You don’t have access to tickets.'];
        }

        return match ($widget->type) {
            DashboardWidgetType::TicketSummary => $this->summary($widget->scope),
            DashboardWidgetType::TicketQueue => $this->queue($widget->scope),
            DashboardWidgetType::TicketsByStatus => $this->byStatus($widget->scope),
            DashboardWidgetType::TicketsByPriority => $this->byPriority($widget->scope),
            DashboardWidgetType::TicketsByCategory => $this->byCategory($widget->scope),
            DashboardWidgetType::ResolvedTrend => $this->resolvedTrend($widget->scope),
            DashboardWidgetType::RecentActivity => $this->recentActivity($widget->scope),
            DashboardWidgetType::Table, DashboardWidgetType::MyDay, DashboardWidgetType::WhosIn, DashboardWidgetType::ChecksDue, DashboardWidgetType::Anniversaries, DashboardWidgetType::ExpiringSoon, DashboardWidgetType::MonthlyTrends => [],
        };
    }

    /**
     * Tickets this widget may count: what the viewer can see, narrowed to
     * their assigned tickets for "Just mine".
     *
     * @return Builder<Ticket>
     */
    private function tickets(WidgetScope $scope): Builder
    {
        return Ticket::query()
            ->visibleTo($this->viewer)
            ->when($scope === WidgetScope::Mine, fn (Builder $q) => $q->where('assignee_id', $this->viewer->id));
    }

    /**
     * Link to the ticket list with the same filter as the widget.
     *
     * @param  array<string, string>  $filters
     */
    private function ticketsUrl(WidgetScope $scope, array $filters = []): string
    {
        $scoped = $scope === WidgetScope::Mine ? ['assignee' => 'me'] : [];

        return route('tickets.index', [...$filters, ...$scoped]);
    }

    /**
     * @return array{tiles: list<array{label: string, value: int, url: string, tone?: string}>}
     */
    private function summary(WidgetScope $scope): array
    {
        $active = $this->tickets($scope)->active();
        $resolvedSince = now()->subDays(7);

        $tiles = [
            ['label' => $scope === WidgetScope::Mine ? 'Assigned to me' : 'Open', 'value' => (clone $active)->count(), 'url' => $this->ticketsUrl($scope)],
            $scope === WidgetScope::Mine
                ? ['label' => 'Waiting on others', 'value' => $this->tickets($scope)->where('status', TicketStatus::Waiting)->count(), 'url' => $this->ticketsUrl($scope, ['status' => 'waiting'])]
                : ['label' => 'Unassigned', 'value' => (clone $active)->whereNull('assignee_id')->count(), 'url' => route('tickets.index', ['assignee' => 'unassigned'])],
            ['label' => 'Urgent', 'value' => (clone $active)->where('priority', TicketPriority::Urgent)->count(), 'url' => $this->ticketsUrl($scope, ['priority' => 'urgent']), 'tone' => 'urgent'],
            ['label' => 'Overdue', 'value' => (clone $active)->where('due_on', '<', today())->count(), 'url' => $this->ticketsUrl($scope, ['due' => 'overdue']), 'tone' => 'urgent'],
            ['label' => 'Resolved in 7 days', 'value' => $this->tickets($scope)->where('resolved_at', '>=', $resolvedSince)->count(), 'url' => $this->ticketsUrl($scope, ['status' => 'all', 'resolved_within' => '7'])],
        ];

        return ['tiles' => $tiles];
    }

    /**
     * @return array{tickets: Collection<int, Ticket>, url: string}
     */
    private function queue(WidgetScope $scope): array
    {
        $tickets = $this->tickets($scope)
            ->active()
            ->with('assignee')
            ->orderByRaw("case priority when 'urgent' then 4 when 'high' then 3 when 'normal' then 2 else 1 end desc")
            ->oldest('created_at')
            ->limit(self::LIST_LIMIT)
            ->get();

        return ['tickets' => $tickets, 'url' => $this->ticketsUrl($scope, ['sort' => 'priority'])];
    }

    /**
     * @return array{bars: list<array{label: string, value: int, url: string}>, total: int}
     */
    private function byStatus(WidgetScope $scope): array
    {
        $counts = $this->tickets($scope)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return $this->bars(array_map(fn (TicketStatus $status): array => [
            'label' => $status->label(),
            'value' => (int) ($counts[$status->value] ?? 0),
            'url' => $this->ticketsUrl($scope, ['status' => $status->value]),
        ], TicketStatus::cases()));
    }

    /**
     * @return array{bars: list<array{label: string, value: int, url: string}>, total: int}
     */
    private function byPriority(WidgetScope $scope): array
    {
        $counts = $this->tickets($scope)->active()->selectRaw('priority, count(*) as total')->groupBy('priority')->pluck('total', 'priority');

        return $this->bars(array_map(fn (TicketPriority $priority): array => [
            'label' => $priority->label(),
            'value' => (int) ($counts[$priority->value] ?? 0),
            'url' => $this->ticketsUrl($scope, ['priority' => $priority->value]),
        ], array_reverse(TicketPriority::cases())));
    }

    /**
     * @return array{bars: list<array{label: string, value: int, url: string}>, total: int}
     */
    private function byCategory(WidgetScope $scope): array
    {
        $counts = $this->tickets($scope)->active()->selectRaw('category, count(*) as total')->groupBy('category')->pluck('total', 'category');

        $bars = [];
        foreach (Ticket::CATEGORIES as $value => $label) {
            if ((int) ($counts[$value] ?? 0) > 0) {
                $bars[] = ['label' => $label, 'value' => (int) $counts[$value], 'url' => $this->ticketsUrl($scope, ['category' => $value])];
            }
        }
        usort($bars, fn (array $a, array $b): int => $b['value'] <=> $a['value']);

        return $this->bars($bars);
    }

    /**
     * Resolved or closed tickets per day. Grouped in PHP so it works the same
     * on MySQL, Oracle and SQLite.
     *
     * @return array{days: list<array{date: Carbon, label: string, value: int}>, total: int, max: int}
     */
    private function resolvedTrend(WidgetScope $scope): array
    {
        $start = now()->startOfDay()->subDays(self::TREND_DAYS - 1);
        $perDay = $this->tickets($scope)
            ->where('resolved_at', '>=', $start)
            ->pluck('resolved_at')
            ->countBy(fn ($resolvedAt): string => Carbon::parse($resolvedAt)->toDateString());

        $days = [];
        for ($day = $start->copy(); $day->lte(now()); $day->addDay()) {
            $days[] = ['date' => $day->copy(), 'label' => $day->format('j M'), 'value' => (int) ($perDay[$day->toDateString()] ?? 0)];
        }

        $values = array_column($days, 'value');

        return ['days' => $days, 'total' => array_sum($values), 'max' => max($values ?: [0])];
    }

    /**
     * One series per thing the viewer may see, each counted per month from
     * the oldest month shown to this one.
     *
     * @return list<array{label: string, url: string, months: list<array{month: Carbon, value: int}>, total: int, max: int}>
     */
    private function monthlyTrends(): array
    {
        $start = now()->startOfMonth()->subMonths(DashboardWidgetType::TREND_MONTHS - 1);
        $series = [];
        if ($this->viewer->can('tickets.view')) {
            $series[] = $this->perMonth('Tickets opened', route('tickets.index'), $start, Ticket::query()->visibleTo($this->viewer)->where('created_at', '>=', $start)->pluck('created_at'));
            $series[] = $this->perMonth('Tickets resolved', route('tickets.index'), $start, Ticket::query()->visibleTo($this->viewer)->where('resolved_at', '>=', $start)->pluck('resolved_at'));
        }
        if ($this->viewer->can('incidents.view')) {
            $series[] = $this->perMonth('Incidents reported', route('incidents.index', ['tab' => 'all']), $start, Incident::visibleTo($this->viewer)->where('occurred_at', '>=', $start)->pluck('occurred_at'));
        }
        if ($this->viewer->can('inspections.view')) {
            $late = Inspection::whereNotNull('due_on')->whereNotNull('completed_at')->where('completed_at', '>=', $start)->get(['due_on', 'completed_at'])
                ->filter(fn (Inspection $inspection): bool => $inspection->completed_at->toDateString() > $inspection->due_on->toDateString())->pluck('completed_at');
            $series[] = $this->perMonth('Inspections done late', route('inspections.schedule'), $start, $late);
        }
        if ($this->viewer->can('first_aid.view')) {
            $series[] = $this->perMonth('First aid given', route('first-aid.index'), $start, FirstAidTreatment::where('occurred_at', '>=', $start)->pluck('occurred_at'));
        }
        if ($this->viewer->can('work_permits.view')) {
            // Approved, whatever happened after: closed or cancelled later still counts.
            $approved = WorkPermit::whereNotNull('decided_at')->where('status', '!=', 'rejected')->where('decided_at', '>=', $start)->pluck('decided_at');
            $series[] = $this->perMonth('Permits approved', route('permits.index', ['tab' => 'all']), $start, $approved);
        }
        if ($this->viewer->can('maintenance.view')) {
            $series[] = $this->perMonth('Maintenance overdue', route('maintenance.index'), $start, $this->maintenanceOverdue($start));
        }

        return $series;
    }

    /**
     * The days maintenance fell due and wasn't done by: done late since, or
     * still not done. Logs from before the due date was kept with each log
     * are taken as due one interval after the task's previous log.
     *
     * @return Collection<int, Carbon>
     */
    private function maintenanceOverdue(Carbon $start): Collection
    {
        $tasks = MaintenanceLog::where('done_on', '>=', $start)->whereNull('due_on')->distinct()->pluck('maintenance_task_id');
        $previous = MaintenanceLog::whereIn('maintenance_task_id', $tasks)
            ->orderBy('done_on')->orderBy('id')->get(['id', 'maintenance_task_id', 'done_on'])->groupBy('maintenance_task_id');
        $every = MaintenanceTask::whereKey($tasks)->pluck('every_days', 'id');

        $doneLate = MaintenanceLog::where('done_on', '>=', $start)->get(['id', 'maintenance_task_id', 'done_on', 'due_on'])
            ->map(function (MaintenanceLog $log) use ($previous, $every): ?Carbon {
                $due = $log->due_on ?? $previous->get($log->maintenance_task_id, collect())
                    ->last(fn (MaintenanceLog $earlier): bool => $earlier->done_on->lt($log->done_on))
                    ?->done_on->copy()->addDays((int) $every[$log->maintenance_task_id]);

                return $due !== null && $log->done_on->gt($due) ? $due : null;
            })
            ->filter(fn (?Carbon $due): bool => $due !== null && $due->gte($start));
        $notDone = MaintenanceTask::where('next_due_on', '>=', $start)->where('next_due_on', '<', today())->pluck('next_due_on');

        return $doneLate->concat($notDone)->values();
    }

    /**
     * @param  Collection<int, mixed>  $moments
     * @return array{label: string, url: string, months: list<array{month: Carbon, value: int}>, total: int, max: int}
     */
    private function perMonth(string $label, string $url, Carbon $start, Collection $moments): array
    {
        $counts = $moments->countBy(fn ($moment): string => Carbon::parse($moment)->format('Y-m'));
        $months = [];
        for ($month = $start->copy(); $month->lte(now()); $month->addMonth()) {
            $months[] = ['month' => $month->copy(), 'value' => (int) ($counts[$month->format('Y-m')] ?? 0)];
        }
        $values = array_column($months, 'value');

        return ['label' => $label, 'url' => $url, 'months' => $months, 'total' => array_sum($values), 'max' => max($values ?: [0])];
    }

    /**
     * Latest replies and changes. "Just mine" covers tickets the viewer opened
     * or is assigned to.
     *
     * @return array{activities: Collection<int, TicketActivity>}
     */
    private function recentActivity(WidgetScope $scope): array
    {
        $tickets = Ticket::query()
            ->visibleTo($this->viewer)
            ->when($scope === WidgetScope::Mine, fn (Builder $q) => $q->where(fn (Builder $mine) => $mine
                ->where('requester_id', $this->viewer->id)
                ->orWhere('assignee_id', $this->viewer->id)))
            ->select('id');

        $activities = TicketActivity::query()
            ->whereIn('ticket_id', $tickets)
            ->visibleTo($this->viewer)
            ->with(['ticket', 'user'])
            ->latest()
            ->latest('id')
            ->limit(self::LIST_LIMIT)
            ->get();

        return ['activities' => $activities];
    }

    /**
     * @param  list<array{label: string, value: int, url: string}>  $bars
     * @return array{bars: list<array{label: string, value: int, url: string}>, total: int, max: int}
     */
    private function bars(array $bars): array
    {
        $values = array_column($bars, 'value');

        return ['bars' => $bars, 'total' => array_sum($values), 'max' => max($values ?: [0])];
    }

    /**
     * The viewer's own day, whoever made the dashboard: today's shift and room
     * bookings, corrective actions due within a week, parcels, keys they
     * hold, policies waiting for them and the rest from myDayMore(). Each
     * part only when they may see it.
     *
     * @return array{shifts: Collection<int, Shift>|null, bookings: Collection<int, RoomBooking>|null, actions: Collection<int, CorrectiveAction>, parcels: Collection<int, Parcel>, keys: Collection<int, KeyIssue>, policies: Collection<int, PolicyDocument>|null, more: list<array{icon: string, text: string, url: string, note: string|null, badge: string|null, overdue: bool}>}
     */
    private function myDay(): array
    {
        $me = $this->viewer;
        $today = today();
        $tomorrow = today()->addDay();

        return [
            'shifts' => $me->can('shifts.view') ? Shift::where('user_id', $me->id)->overlapping($today, $tomorrow)->orderBy('starts_at')->get() : null,
            'bookings' => $me->can('rooms.view') ? RoomBooking::where('user_id', $me->id)->overlapping($today, $tomorrow)->with('room')->orderBy('starts_at')->get() : null,
            'actions' => CorrectiveAction::where('owner_id', $me->id)->whereNull('done_at')
                ->where('due_on', '<', today()->addDays(8)->toDateString())->orderBy('due_on')->limit(self::LIST_LIMIT)->get(),
            'parcels' => Parcel::where('user_id', $me->id)->waiting()->orderBy('received_at')->get(),
            'keys' => KeyIssue::where('user_id', $me->id)->whereNull('returned_at')->with('siteKey')->orderBy('due_back_on')->get(),
            'policies' => $me->can('policies.view') ? PolicyDocument::toConfirmBy($me)->orderBy('title')->get() : null,
            'more' => $this->myDayMore(),
        ];
    }

    /**
     * The rest of the viewer's day from the newer registers: today's desk,
     * pool car, charger slot and events, an on-call week, card payments to
     * explain and access reviews due within a week.
     *
     * @return list<array{icon: string, text: string, url: string, note: string|null, badge: string|null, overdue: bool}>
     */
    private function myDayMore(): array
    {
        $me = $this->viewer;
        $today = today();
        $tomorrow = today()->addDay();
        $item = fn (string $icon, string $text, string $url, ?string $note = null, ?string $badge = null, bool $overdue = false): array => compact('icon', 'text', 'url', 'note', 'badge', 'overdue');
        $items = [];

        if ($me->can('desks.book')) {
            foreach (DeskBooking::whereBelongsTo($me)->whereDate('booked_on', $today)->with('desk')->get() as $booking) {
                $items[] = $item('grid', 'Desk '.($booking->desk?->code ?? ''), route('desks.index'), $booking->desk?->area);
            }
        }
        if ($me->can('fleet.book')) {
            foreach (VehicleBooking::whereBelongsTo($me)->overlapping($today, $tomorrow)->with('vehicle')->orderBy('starts_at')->get() as $booking) {
                $items[] = $item('truck', $booking->starts_at->format('H:i').'–'.$booking->ends_at->format('H:i').' '.($booking->vehicle?->label() ?? 'Pool car'), route('pool-vehicles.index'), $booking->purpose);
            }
        }
        if ($me->can('ev_charging.view')) {
            foreach (EvChargerBooking::whereBelongsTo($me)->overlapping($today, $tomorrow)->with('charger')->orderBy('starts_at')->get() as $booking) {
                $items[] = $item('zap', $booking->starts_at->format('H:i').'–'.$booking->ends_at->format('H:i').' charging', route('ev-charging.index'), $booking->charger?->name);
            }
        }
        if ($me->can('events.view')) {
            foreach (EventSignup::whereBelongsTo($me)->where('status', 'going')->whereHas('event', fn ($query) => $query->whereNull('cancelled_at')->where('starts_at', '>=', $today)->where('starts_at', '<', $tomorrow))->with('event')->get() as $signup) {
                $items[] = $item('calendar', $signup->event->starts_at->format('H:i').' '.$signup->event->title, route('events.show', $signup->event), $signup->event->location);
            }
        }
        if ($me->can('on_call.view') && OnCallWeek::whereBelongsTo($me)->whereDate('week_starting', '>=', $today->copy()->subDays(6))->whereDate('week_starting', '<=', $today)->exists()) {
            $items[] = $item('bell', 'You’re on call this week', route('on-call.index'));
        }
        if ($me->can('card_transactions.view')) {
            $toExplain = CardTransaction::whereIn('status', ['unexplained', 'queried'])->whereIn('company_card_id', CompanyCard::where('holder_id', $me->id)->select('id'))->count();
            if ($toExplain > 0) {
                $items[] = $item('receipt', $toExplain.' card '.str('payment')->plural($toExplain).' to explain', route('company-cards.index', ['tab' => 'unexplained']));
            }
        }
        foreach (AccessReview::where('reviewer_id', $me->id)->where('status', 'open')->whereDate('due_on', '<=', $today->copy()->addDays(7))->orderBy('due_on')->get() as $review) {
            $items[] = $item('shield', 'Access review: '.$review->system, route('access-reviews.show', $review), null, $review->isOverdue() ? 'Overdue' : ($review->due_on->isToday() ? 'Today' : $review->due_on->format('D j M')), $review->isOverdue());
        }

        return $items;
    }

    /**
     * Today's in/out board: a count for each status and who is in the office.
     *
     * @return array{counts: array<string, int>, inOffice: Collection<int, User>, total: int}
     */
    private function whosIn(): array
    {
        $board = WhereaboutsController::board(CarbonImmutable::today());

        return [
            'counts' => $board->countBy('status')->all(),
            'inOffice' => $board->where('status', 'office')->pluck('user')->values(),
            'total' => $board->count(),
        ];
    }

    /**
     * People whose work anniversary falls in the next ANNIVERSARY_DAYS days
     * (today included), soonest first. Someone who started on 29 February
     * celebrates on 28 February in other years.
     *
     * @return list<array{user: User, on: CarbonImmutable, years: int}>
     */
    private function anniversaries(): array
    {
        $today = CarbonImmutable::today();
        $until = $today->addDays(DashboardWidgetType::ANNIVERSARY_DAYS);

        return User::whereNotNull('started_on')->where('started_on', '<', $today->subYear()->addDays(DashboardWidgetType::ANNIVERSARY_DAYS + 1)->toDateString())
            ->orderBy('name')->get(['id', 'name', 'username', 'started_on'])
            ->map(function (User $person) use ($today): array {
                $started = CarbonImmutable::parse($person->started_on);
                $years = max(1, $today->year - $started->year);
                $on = $started->addYearsNoOverflow($years);
                if ($on->lt($today)) {
                    $years++;
                    $on = $started->addYearsNoOverflow($years);
                }

                return ['user' => $person, 'on' => $on, 'years' => $years];
            })
            ->filter(fn (array $row): bool => $row['on']->lte($until))
            ->sortBy(fn (array $row): string => $row['on']->format('Ymd').$row['user']->name)
            ->values()->all();
    }

    /**
     * The registers whose checks run on a timer: for each one the viewer
     * may see, how many are overdue (or failed) and how many are due soon.
     *
     * @return list<array{label: string, url: string, late: int, lateLabel: string, soon: int, soonLabel: string}>
     */
    private function checksDue(): array
    {
        $rows = [];

        if ($this->viewer->can('pat.view')) {
            $states = PatAppliance::inUse()->with('lastTest')->get()->countBy(fn (PatAppliance $appliance): string => $appliance->status());
            $rows[] = ['label' => 'PAT testing', 'url' => route('pat.index'), 'late' => ($states['overdue'] ?? 0) + ($states['failed'] ?? 0), 'lateLabel' => 'overdue or failed', 'soon' => $states['due'] ?? 0, 'soonLabel' => 'due in '.PatAppliance::DUE_SOON_DAYS.' days'];
        }

        if ($this->viewer->can('fire_safety.view')) {
            $states = FireExtinguisher::all()->countBy(fn (FireExtinguisher $extinguisher): string => $extinguisher->serviceState());
            $rows[] = ['label' => 'Extinguishers', 'url' => route('fire-safety.index'), 'late' => $states['overdue'] ?? 0, 'lateLabel' => 'service overdue', 'soon' => $states['soon'] ?? 0, 'soonLabel' => 'due in '.FireExtinguisher::DUE_SOON_DAYS.' days'];
        }

        if ($this->viewer->can('asbestos.view')) {
            $states = AsbestosItem::inPlace()->with('lastInspection')->get()->countBy(fn (AsbestosItem $item): string => $item->status());
            $rows[] = ['label' => 'Asbestos', 'url' => route('asbestos.index'), 'late' => ($states['overdue'] ?? 0) + ($states['damaged'] ?? 0), 'lateLabel' => 'overdue or damaged', 'soon' => $states['due'] ?? 0, 'soonLabel' => 'due in '.AsbestosItem::DUE_SOON_DAYS.' days'];
        }

        if ($this->viewer->can('lifting.view')) {
            $states = LiftingEquipment::inUse()->with('lastExamination')->get()->countBy(fn (LiftingEquipment $item): string => $item->status());
            $rows[] = ['label' => 'Lifting equipment', 'url' => route('lifting.index'), 'late' => ($states['overdue'] ?? 0) + ($states['never'] ?? 0) + ($states['unsafe'] ?? 0) + ($states['repair_overdue'] ?? 0), 'lateLabel' => 'not to be used', 'soon' => $states['due'] ?? 0, 'soonLabel' => 'due in '.LiftingEquipment::DUE_SOON_DAYS.' days'];
        }

        if ($this->viewer->can('fire_safety.view')) {
            $states = EmergencyLight::inUse()->with(['lastTest', 'lastAnnualTest'])->get()->countBy(fn (EmergencyLight $light): string => $light->status());
            $rows[] = ['label' => 'Emergency lighting', 'url' => route('emergency-lighting.index'), 'late' => ($states['failed'] ?? 0) + ($states['never'] ?? 0) + ($states['overdue'] ?? 0), 'lateLabel' => 'failed or overdue', 'soon' => $states['due'] ?? 0, 'soonLabel' => 'due in '.EmergencyLight::DUE_SOON_DAYS.' days'];
            $states = FireDoor::inUse()->with('lastInspection')->get()->countBy(fn (FireDoor $door): string => $door->status());
            $rows[] = ['label' => 'Fire doors', 'url' => route('fire-doors.index'), 'late' => ($states['failed'] ?? 0) + ($states['never'] ?? 0) + ($states['overdue'] ?? 0), 'lateLabel' => 'failed or overdue', 'soon' => $states['due'] ?? 0, 'soonLabel' => 'due in '.FireDoor::DUE_SOON_DAYS.' days'];
        }

        if ($this->viewer->can('ladders.view')) {
            $states = Ladder::inUse()->with('lastInspection')->get()->countBy(fn (Ladder $ladder): string => $ladder->status());
            $rows[] = ['label' => 'Ladders', 'url' => route('ladders.index'), 'late' => ($states['failed'] ?? 0) + ($states['never'] ?? 0) + ($states['overdue'] ?? 0), 'lateLabel' => 'not to be used', 'soon' => $states['due'] ?? 0, 'soonLabel' => 'due in '.Ladder::DUE_SOON_DAYS.' days'];
        }

        if ($this->viewer->can('defibrillators.view')) {
            $states = Defibrillator::inUse()->with('lastCheck')->get()->countBy(fn (Defibrillator $defibrillator): string => $defibrillator->status());
            $rows[] = ['label' => 'Defibrillators', 'url' => route('defibrillators.index'), 'late' => ($states['failed'] ?? 0) + ($states['expired'] ?? 0) + ($states['never'] ?? 0) + ($states['overdue'] ?? 0), 'lateLabel' => 'not ready or check overdue', 'soon' => $states['expiring'] ?? 0, 'soonLabel' => 'pads or battery expiring'];
        }

        if ($this->viewer->can('safety_stations.view')) {
            $states = SafetyStation::inUse()->with('lastCheck')->get()->countBy(fn (SafetyStation $station): string => $station->status());
            $rows[] = ['label' => 'Eyewash and spill kits', 'url' => route('safety-stations.index'), 'late' => ($states['failed'] ?? 0) + ($states['expired'] ?? 0) + ($states['never'] ?? 0) + ($states['overdue'] ?? 0), 'lateLabel' => 'failed, expired or overdue', 'soon' => ($states['due'] ?? 0) + ($states['expiring'] ?? 0), 'soonLabel' => 'due soon or expiring'];
        }

        if ($this->viewer->can('fire_safety.view')) {
            $assessments = FireRiskAssessment::currentByBuilding();
            $rows[] = ['label' => 'Fire risk assessments', 'url' => route('fire-risk.index'), 'late' => $assessments->filter(fn (FireRiskAssessment $assessment): bool => $assessment->reviewStatus() === 'overdue' || $assessment->overdueActionCount() > 0)->count(), 'lateLabel' => 'review or actions overdue', 'soon' => $assessments->filter(fn (FireRiskAssessment $assessment): bool => $assessment->reviewStatus() === 'due')->count(), 'soonLabel' => 'review due in '.FireRiskAssessment::DUE_SOON_DAYS.' days'];
        }

        if ($this->viewer->can('building_certificates.view')) {
            $states = BuildingCertificate::current()->countBy(fn (BuildingCertificate $certificate): string => $certificate->status());
            $rows[] = ['label' => 'Building certificates', 'url' => route('building-certificates.index'), 'late' => ($states['expired'] ?? 0) + ($states['unsatisfactory'] ?? 0), 'lateLabel' => 'expired or unsatisfactory', 'soon' => $states['expiring'] ?? 0, 'soonLabel' => 'expiring in '.BuildingCertificate::EXPIRING_DAYS.' days'];
        }

        if ($this->viewer->can('racking.view')) {
            $states = RackingRun::inUse()->with(['lastInspection', 'lastExpertInspection', 'openDamages'])->get()->countBy(fn (RackingRun $run): string => $run->status());
            $rows[] = ['label' => 'Racking', 'url' => route('racking.index'), 'late' => ($states['red'] ?? 0) + ($states['never'] ?? 0) + ($states['overdue'] ?? 0), 'lateLabel' => 'red damage or inspection overdue', 'soon' => $states['amber'] ?? 0, 'soonLabel' => 'amber damage to repair'];
        }

        if ($this->viewer->can('forklifts.view')) {
            $states = Forklift::inUse()->with('lastCheck')->get()->countBy(fn (Forklift $truck): string => $truck->status());
            $licences = ForkliftOperator::all()->countBy(fn (ForkliftOperator $operator): string => $operator->status());
            $rows[] = ['label' => 'Forklifts', 'url' => route('forklifts.index'), 'late' => ($states['failed'] ?? 0) + ($licences['expired'] ?? 0), 'lateLabel' => 'off road or licence expired', 'soon' => $states['unchecked'] ?? 0, 'soonLabel' => 'not checked today'];
        }

        if ($this->viewer->can('lev.view')) {
            $states = LevSystem::inUse()->with('lastExamination')->get()->countBy(fn (LevSystem $system): string => $system->status());
            $rows[] = ['label' => 'Extraction (LEV)', 'url' => route('lev.index'), 'late' => ($states['failed'] ?? 0) + ($states['never'] ?? 0) + ($states['overdue'] ?? 0), 'lateLabel' => 'failed or overdue', 'soon' => $states['due'] ?? 0, 'soonLabel' => 'due in '.LevSystem::DUE_SOON_DAYS.' days'];
        }

        if ($this->viewer->can('peeps.view_all')) {
            $states = EvacuationPlan::all()->countBy(fn (EvacuationPlan $plan): string => $plan->status());
            $rows[] = ['label' => 'Evacuation plans', 'url' => route('peeps.index'), 'late' => ($states['overdue'] ?? 0) + ($states['ended'] ?? 0), 'lateLabel' => 'review overdue or ended', 'soon' => $states['due'] ?? 0, 'soonLabel' => 'review due in '.EvacuationPlan::DUE_SOON_DAYS.' days'];
        }

        if ($this->viewer->can('safety_roles.view')) {
            $cover = SafetyCover::rows();
            $rows[] = ['label' => 'Safety roles', 'url' => route('safety-roles.index'), 'late' => $cover->where('short', true)->count(), 'lateLabel' => 'short of cover today', 'soon' => $cover->sum(fn (array $row): int => $row['holders']->where('qualification', 'expiring')->count()), 'soonLabel' => 'certificates running out'];
        }

        if ($this->viewer->can('fridges.view')) {
            $states = Fridge::inUse()->with('lastReading')->get()->countBy(fn (Fridge $fridge): string => $fridge->status());
            $rows[] = ['label' => 'Fridges', 'url' => route('fridges.index'), 'late' => $states['out'] ?? 0, 'lateLabel' => 'out of range', 'soon' => $states['missing'] ?? 0, 'soonLabel' => 'not read today'];
        }

        return [...$rows, ...$this->plantAndGovernanceChecksDue()];
    }

    /**
     * The plant, IT and governance registers on a cycle: pressure systems,
     * F-gas, backups, access reviews, continuity tests, the legal register,
     * records retention and stock nearing its expiry date.
     *
     * @return list<array{label: string, url: string, late: int, lateLabel: string, soon: int, soonLabel: string}>
     */
    private function plantAndGovernanceChecksDue(): array
    {
        $rows = [];

        if ($this->viewer->can('pressure.view')) {
            $states = PressureSystem::inUse()->with('lastExamination')->get()->countBy(fn (PressureSystem $system): string => $system->status());
            $rows[] = ['label' => 'Pressure systems', 'url' => route('pressure.index'), 'late' => ($states['unsafe'] ?? 0) + ($states['repairs'] ?? 0) + ($states['no_scheme'] ?? 0) + ($states['never'] ?? 0) + ($states['overdue'] ?? 0), 'lateLabel' => 'unsafe, no scheme or overdue', 'soon' => $states['due'] ?? 0, 'soonLabel' => 'due in '.PressureSystem::DUE_SOON_DAYS.' days'];
        }

        if ($this->viewer->can('fgas.view')) {
            $states = FgasUnit::inUse()->with('lastCheck')->get()->countBy(fn (FgasUnit $unit): string => $unit->status());
            $rows[] = ['label' => 'F-gas', 'url' => route('fgas.index'), 'late' => ($states['leak'] ?? 0) + ($states['never'] ?? 0) + ($states['overdue'] ?? 0), 'lateLabel' => 'leaking or check overdue', 'soon' => $states['due'] ?? 0, 'soonLabel' => 'due in '.FgasUnit::DUE_SOON_DAYS.' days'];
        }

        if ($this->viewer->can('backups.view')) {
            $jobs = BackupJob::with(['latestBackupCheck', 'latestRestoreTest'])->where('status', 'active')->get();
            $rows[] = ['label' => 'Backups', 'url' => route('backups.index'), 'late' => $jobs->filter(fn (BackupJob $job): bool => $job->isFailing() || $job->isCheckDue())->count(), 'lateLabel' => 'failing or check due', 'soon' => $jobs->filter(fn (BackupJob $job): bool => $job->isRestoreTestDue())->count(), 'soonLabel' => 'restore test due'];
        }

        if ($this->viewer->can('access_reviews.view')) {
            $open = AccessReview::where('status', 'open')->get(['id', 'status', 'due_on']);
            $rows[] = ['label' => 'Access reviews', 'url' => route('access-reviews.index'), 'late' => $open->filter(fn (AccessReview $review): bool => $review->isOverdue())->count(), 'lateLabel' => 'overdue', 'soon' => $open->filter(fn (AccessReview $review): bool => ! $review->isOverdue() && $review->due_on->lte(today()->addDays(self::SOON_DAYS)))->count(), 'soonLabel' => 'due in '.self::SOON_DAYS.' days'];
        }

        if ($this->viewer->can('continuity.view')) {
            $plans = ContinuityPlan::with('latestExercise')->get();
            $rows[] = ['label' => 'Continuity tests', 'url' => route('continuity.index'), 'late' => $plans->filter(fn (ContinuityPlan $plan): bool => $plan->isTestDue())->count(), 'lateLabel' => 'test due', 'soon' => $plans->filter(fn (ContinuityPlan $plan): bool => ! $plan->isTestDue() && $plan->testDueOn()->lte(today()->addDays(self::SOON_DAYS)))->count(), 'soonLabel' => 'due in '.self::SOON_DAYS.' days'];
        }

        if ($this->viewer->can('legal.view')) {
            $requirements = LegalRequirement::with('latestEvaluation')->get();
            $rows[] = ['label' => 'Legal register', 'url' => route('legal.index'), 'late' => $requirements->filter(fn (LegalRequirement $requirement): bool => $requirement->isFallingShort())->count(), 'lateLabel' => 'falling short', 'soon' => $requirements->filter(fn (LegalRequirement $requirement): bool => $requirement->isEvaluationDue())->count(), 'soonLabel' => 'evaluation due'];
        }

        if ($this->viewer->can('retention.view')) {
            $rules = RetentionRule::with('lastDisposal')->get();
            $rows[] = ['label' => 'Records retention', 'url' => route('retention.index'), 'late' => $rules->filter(fn (RetentionRule $rule): bool => $rule->isDisposalDue())->count(), 'lateLabel' => 'disposal due', 'soon' => $rules->filter(fn (RetentionRule $rule): bool => $rule->isReviewDue())->count(), 'soonLabel' => 'review due'];
        }

        if ($this->viewer->can('stock.view')) {
            $batches = StockBatch::expiring()->get(['id', 'expires_on', 'quantity']);
            $rows[] = ['label' => 'Stock expiry', 'url' => route('stock.batches.expiring'), 'late' => $batches->filter(fn (StockBatch $batch): bool => $batch->isExpired())->count(), 'lateLabel' => 'batches past their date', 'soon' => $batches->reject(fn (StockBatch $batch): bool => $batch->isExpired())->count(), 'soonLabel' => 'expire in '.StockBatch::EXPIRING_DAYS.' days'];
        }

        return $rows;
    }
}
