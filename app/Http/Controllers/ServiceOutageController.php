<?php

namespace App\Http\Controllers;

use App\Models\ServiceOutage;
use App\Models\User;
use App\Notifications\DueDateReminder;
use App\Support\CurrentUser;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Service outages: anyone can see what is down and report something that
 * is; IT posts updates while it is fixed and says what caused it.
 */
class ServiceOutageController extends Controller
{
    /**
     * How many days the availability figures cover.
     */
    private const WINDOW_DAYS = 30;

    public function index(Request $request): View
    {
        $tab = $request->query('tab') === 'past' ? 'past' : 'open';
        $open = ServiceOutage::with(['reportedBy', 'latestUpdate'])->where('status', 'open')->orderByDesc('started_at')->get();

        return view('outages.index', [
            'tab' => $tab,
            'outages' => $tab === 'open' ? $open : ServiceOutage::with('reportedBy')->whereIn('status', ['resolved', 'dismissed'])
                ->orderByDesc('started_at')->orderByDesc('id')->limit(100)->get(),
            'openCount' => $open->count(),
            'downCount' => $open->where('impact', 'down')->count(),
            'availability' => $this->availability(),
            'windowDays' => self::WINDOW_DAYS,
            'services' => ServiceOutage::query()->distinct()->orderBy('service')->limit(200)->pluck('service'),
        ]);
    }

    /**
     * Reports an outage. If the same service is already down it says so
     * rather than opening it twice, also when two people report it at the
     * same moment: the open key's unique index lets only one of them in.
     */
    public function store(Request $request): RedirectResponse
    {
        $me = CurrentUser::get();
        $data = $request->validate([
            'service' => ['required', 'string', 'max:100'],
            'impact' => ['required', Rule::in(array_keys(ServiceOutage::IMPACTS))],
            'summary' => ['required', 'string', 'max:300'],
            'started_at' => ['required', 'date', 'before_or_equal:now', 'after_or_equal:'.now()->subDays(ServiceOutage::LOOKBACK_DAYS)->toDateTimeString()],
        ], [
            'service.required' => 'Say what is down, e.g. “Email” or “WMS”.',
            'summary.required' => 'Say what you see, e.g. “Can’t log in, error 503”.',
            'started_at.before_or_equal' => 'That time hasn’t come yet.',
            'started_at.after_or_equal' => 'Only outages from the last '.ServiceOutage::LOOKBACK_DAYS.' days can be logged.',
        ]);

        $service = trim($data['service']);
        $known = fn (): ?ServiceOutage => ServiceOutage::where('open_key', ServiceOutage::openKeyFor($service))->first();
        $alreadyKnown = fn (ServiceOutage $outage): RedirectResponse => redirect()->route('outages.show', $outage)
            ->with('status', 'IT already know '.$outage->service.' isn’t working. Updates appear here.');
        if ($open = $known()) {
            return $alreadyKnown($open);
        }

        try {
            $outage = ServiceOutage::create([
                ...$data,
                'initial_impact' => $data['impact'],
                'service' => $service,
                'summary' => trim($data['summary']),
                'started_at' => CarbonImmutable::parse($data['started_at'])->startOfMinute(),
                'status' => 'open',
                'reported_by_id' => $me->id,
            ]);
        } catch (UniqueConstraintViolationException) {
            return $alreadyKnown($known() ?? abort(409, 'Someone has just reported it; reload the page.'));
        }

        Notification::send($this->managers($me), new DueDateReminder(
            'Outage reported: '.$outage->service,
            $outage->impactLabel().'. '.$outage->summary.' Reported by '.$me->name.'.',
            route('outages.show', $outage),
        ));

        return redirect()->route('outages.show', $outage)->with('status', 'Reported. IT have been told; updates appear here.');
    }

    public function show(ServiceOutage $serviceOutage): View
    {
        return view('outages.show', [
            'outage' => $serviceOutage->load('reportedBy'),
            'updates' => $serviceOutage->updates()->with('postedBy')->limit(200)->get(),
        ]);
    }

    /**
     * Posts a progress update, and can change how bad it is.
     */
    public function postUpdate(Request $request, ServiceOutage $serviceOutage): RedirectResponse
    {
        $me = CurrentUser::get();
        $data = $request->validateWithBag('update', [
            'body' => ['required', 'string', 'max:1000'],
            'impact' => ['required', Rule::in(array_keys(ServiceOutage::IMPACTS))],
        ], ['body.required' => 'Say what’s happening.']);

        DB::connection($serviceOutage->getConnectionName())->transaction(function () use ($serviceOutage, $data, $me): void {
            $this->transition($serviceOutage, ['impact' => $data['impact']]);
            $serviceOutage->updates()->create(['body' => trim($data['body']), 'impact' => $data['impact'], 'posted_by_id' => $me->id]);
        });
        $this->tellReporter($serviceOutage->refresh(), $me, 'Update on '.$serviceOutage->service, trim($data['body']));

        return redirect()->route('outages.show', $serviceOutage)->with('status', 'Update posted.');
    }

    /**
     * Ends it: when it came back and what caused it.
     */
    public function resolve(Request $request, ServiceOutage $serviceOutage): RedirectResponse
    {
        $me = CurrentUser::get();
        $data = $request->validateWithBag('resolve', [
            'resolved_at' => ['required', 'date', 'before_or_equal:now', 'after_or_equal:'.$serviceOutage->started_at->toDateTimeString()],
            'cause' => ['required', 'string', 'max:1000'],
        ], [
            'resolved_at.before_or_equal' => 'That time hasn’t come yet.',
            'resolved_at.after_or_equal' => 'It can’t have come back before it went down ('.$serviceOutage->started_at->format('j M H:i').').',
            'cause.required' => 'Say what caused it and what fixed it.',
        ]);

        $resolvedAt = CarbonImmutable::parse($data['resolved_at'])->startOfMinute();
        $this->transition($serviceOutage, ['status' => 'resolved', 'resolved_at' => $resolvedAt->max($serviceOutage->started_at), 'cause' => trim($data['cause'])]);
        $serviceOutage->refresh();
        $this->tellReporter($serviceOutage, $me, $serviceOutage->service.' is working again', trim($data['cause']));

        return redirect()->route('outages.show', $serviceOutage)
            ->with('status', 'Resolved after '.ServiceOutage::durationLabel($serviceOutage->minutesBetween()).'.');
    }

    /**
     * Closes a report that turned out not to be an outage, so it doesn't
     * count against the service.
     */
    public function dismiss(Request $request, ServiceOutage $serviceOutage): RedirectResponse
    {
        $me = CurrentUser::get();
        $data = $request->validateWithBag('dismiss', [
            'cause' => ['required', 'string', 'max:1000'],
        ], ['cause.required' => 'Say why it wasn’t an outage, e.g. “Password expired”.']);

        $this->transition($serviceOutage, ['status' => 'dismissed', 'resolved_at' => now()->max($serviceOutage->started_at), 'cause' => trim($data['cause'])]);
        $this->tellReporter($serviceOutage->refresh(), $me, $serviceOutage->service.': not an outage', trim($data['cause']));

        return redirect()->route('outages.show', $serviceOutage)->with('status', 'Closed as not an outage. It won’t count against '.$serviceOutage->service.'.');
    }

    /**
     * Changes an open outage, unless someone else closed it first.
     *
     * @param  array<string, mixed>  $changes
     */
    private function transition(ServiceOutage $outage, array $changes): void
    {
        $closing = isset($changes['status']) && $changes['status'] !== 'open' ? ['open_key' => null] : [];
        $changed = ServiceOutage::whereKey($outage->id)->where('status', 'open')
            ->update([...$outage->newInstance()->forceFill($changes)->getAttributes(), ...$closing, 'updated_at' => now()]);
        abort_unless($changed === 1, 409, 'It has already been closed; reload the page.');
    }

    /**
     * Everyone who looks after outages, apart from me.
     *
     * @return Collection<int, User>
     */
    private function managers(User $me): Collection
    {
        return User::with(['tags', 'department.tags'])->get()
            ->filter(fn (User $user): bool => $user->id !== $me->id && $user->hasPermission('outages.manage'))->values();
    }

    private function tellReporter(ServiceOutage $outage, User $me, string $title, string $detail): void
    {
        if ($outage->reportedBy !== null && $outage->reported_by_id !== $me->id) {
            $outage->reportedBy->notify(new DueDateReminder($title, $detail, route('outages.show', $outage)));
        }
    }

    /**
     * Per service over the last WINDOW_DAYS days: how many outages, how
     * long it was down or struggling, and the share of time it was up.
     *
     * @return Collection<int, array{service: string, count: int, down: int, degraded: int, percent: float}>
     */
    private function availability(): Collection
    {
        $to = CarbonImmutable::now();
        $from = $to->subDays(self::WINDOW_DAYS);
        $windowMinutes = self::WINDOW_DAYS * 24 * 60;

        return ServiceOutage::whereIn('status', ['open', 'resolved'])
            ->where('started_at', '<', $to)
            ->where(fn ($query) => $query->whereNull('resolved_at')->orWhere('resolved_at', '>', $from))
            ->with('updates')->get()
            ->groupBy(fn (ServiceOutage $outage): string => mb_strtolower($outage->service))
            ->map(function (Collection $outages) use ($from, $to, $windowMinutes): array {
                $minutes = $outages->map(fn (ServiceOutage $outage): array => $outage->impactMinutesBetween($from, $to));
                $down = $minutes->sum('down');

                return [
                    'service' => $outages->sortByDesc('started_at')->first()->service,
                    'count' => $outages->count(),
                    'down' => $down,
                    'degraded' => $minutes->sum('degraded'),
                    'percent' => round(100 * max(0, $windowMinutes - $down) / $windowMinutes, 2),
                ];
            })
            ->sortBy([['percent', 'asc'], ['service', 'asc']])
            ->values();
    }
}
