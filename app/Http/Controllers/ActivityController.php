<?php

namespace App\Http\Controllers;

use App\Models\Incident;
use App\Models\IncidentNote;
use App\Models\MaintenanceLog;
use App\Models\Patrol;
use App\Models\TicketActivity;
use App\Models\TrainingRecord;
use App\Models\User;
use App\Models\Visitor;
use App\Models\WorkOrder;
use App\Models\WorkOrderNote;
use App\Support\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * What happened recently across Fort Vale: ticket changes and replies,
 * incidents, visitors, training and maintenance, newest first. Each kind
 * only shows to people allowed to see it, and only the items they may open.
 */
class ActivityController extends Controller
{
    /** How far back the feed goes. */
    public const DAYS = 14;

    /** The most events read from each kind, and shown in total. */
    public const PER_KIND = 60;

    public const LIMIT = 100;

    /** @var array<string, array{label: string, permission: string}> */
    public const KINDS = [
        'tickets' => ['label' => 'Tickets', 'permission' => 'tickets.view'],
        'incidents' => ['label' => 'Incidents', 'permission' => 'incidents.view'],
        'visitors' => ['label' => 'Visitors', 'permission' => 'visitors.view'],
        'training' => ['label' => 'Training', 'permission' => 'training.view'],
        'maintenance' => ['label' => 'Maintenance', 'permission' => 'maintenance.view'],
        'work_orders' => ['label' => 'Work orders', 'permission' => 'work_orders.view'],
        'patrols' => ['label' => 'Patrols', 'permission' => 'patrols.view'],
    ];

    public function index(Request $request): View
    {
        $me = CurrentUser::get();
        $kinds = array_filter(self::KINDS, fn (array $kind): bool => $me->can($kind['permission']));
        $only = array_key_exists($chosen = (string) $request->string('kind'), $kinds) ? $chosen : null;
        $since = now()->subDays(self::DAYS)->startOfDay();

        $events = collect();
        foreach (array_keys($kinds) as $kind) {
            if ($only === null || $only === $kind) {
                $events = $events->concat($this->{Str::camel($kind)}($me, $since));
            }
        }

        return view('activity.index', [
            'days' => $events->sortByDesc('at')->take(self::LIMIT)->groupBy(fn (array $event): string => $event['at']->toDateString()),
            'kinds' => $kinds,
            'only' => $only,
        ]);
    }

    /**
     * @return Collection<int, array{at: Carbon, kind: string, actor: string, text: string, target: string, url: string}>
     */
    private function tickets(User $me, Carbon $since): Collection
    {
        return TicketActivity::with(['ticket', 'user'])
            ->whereHas('ticket', fn (Builder $ticket) => $ticket->visibleTo($me))
            ->where('created_at', '>=', $since)
            ->latest('id')->limit(self::PER_KIND)->get()
            ->map(fn (TicketActivity $activity): array => [
                'at' => $activity->created_at,
                'kind' => 'tickets',
                'actor' => $activity->user?->name ?? 'Someone',
                'text' => $activity->type === 'comment' ? 'replied' : $activity->summary(),
                'target' => "#{$activity->ticket->id} {$activity->ticket->subject}",
                'url' => route('tickets.show', $activity->ticket).($activity->type === 'comment' ? "#reply-{$activity->id}" : ''),
            ]);
    }

    /**
     * New incidents and their timeline entries.
     *
     * @return Collection<int, array{at: Carbon, kind: string, actor: string, text: string, target: string, url: string}>
     */
    private function incidents(User $me, Carbon $since): Collection
    {
        $reported = Incident::visibleTo($me)->with('reporter')->where('created_at', '>=', $since)->latest('id')->limit(self::PER_KIND)->get()
            ->map(fn (Incident $incident): array => [
                'at' => $incident->created_at,
                'kind' => 'incidents',
                'actor' => $incident->reporter?->name ?? 'Someone',
                'text' => 'reported '.mb_strtolower($incident->severityLabel()).' severity '.mb_strtolower($incident->typeLabel()),
                'target' => "#{$incident->id} {$incident->title}",
                'url' => route('incidents.show', $incident),
            ]);

        $notes = IncidentNote::with(['user'])
            ->whereIn('incident_id', Incident::visibleTo($me)->select('id'))
            ->where('created_at', '>=', $since)->latest('id')->limit(self::PER_KIND)->get();
        $titles = Incident::whereKey($notes->pluck('incident_id')->unique()->all())->pluck('title', 'id');

        return $reported->concat($notes->map(fn (IncidentNote $note): array => [
            'at' => $note->created_at,
            'kind' => 'incidents',
            'actor' => $note->user?->name ?? 'Someone',
            'text' => $note->change ?? 'added a note',
            'target' => "#{$note->incident_id} ".($titles[$note->incident_id] ?? ''),
            'url' => route('incidents.show', $note->incident_id).'#timeline',
        ]));
    }

    /**
     * Visitors signing in and out.
     *
     * @return Collection<int, array{at: Carbon, kind: string, actor: string, text: string, target: string, url: string}>
     */
    private function visitors(User $me, Carbon $since): Collection
    {
        $visits = Visitor::with('host')
            ->where(fn (Builder $query) => $query->where('arrived_at', '>=', $since)->orWhere('left_at', '>=', $since))
            ->latest('id')->limit(self::PER_KIND)->get();

        return $visits->flatMap(fn (Visitor $visitor): array => array_values(array_filter([
            $visitor->arrived_at?->gte($since) ? [
                'at' => $visitor->arrived_at, 'kind' => 'visitors', 'actor' => $visitor->name,
                'text' => 'signed in'.($visitor->host ? " to see {$visitor->host->name}" : ''), 'target' => $visitor->company ?? '',
                'url' => route('visitors.index', ['view' => 'all', 'q' => $visitor->name]),
            ] : null,
            $visitor->left_at?->gte($since) ? [
                'at' => $visitor->left_at, 'kind' => 'visitors', 'actor' => $visitor->name,
                'text' => 'signed out', 'target' => $visitor->company ?? '',
                'url' => route('visitors.index', ['view' => 'all', 'q' => $visitor->name]),
            ] : null,
        ])));
    }

    /**
     * @return Collection<int, array{at: Carbon, kind: string, actor: string, text: string, target: string, url: string}>
     */
    private function training(User $me, Carbon $since): Collection
    {
        return TrainingRecord::with(['user', 'course'])->where('created_at', '>=', $since)->latest('id')->limit(self::PER_KIND)->get()
            ->map(fn (TrainingRecord $record): array => [
                'at' => $record->created_at,
                'kind' => 'training',
                'actor' => $record->user?->name ?? 'Someone',
                'text' => 'completed '.$record->course->name,
                'target' => $record->expires_on ? 'valid until '.$record->expires_on->format('j M Y') : '',
                'url' => route('directory.show', $record->user).'#training',
            ]);
    }

    /**
     * @return Collection<int, array{at: Carbon, kind: string, actor: string, text: string, target: string, url: string}>
     */
    private function maintenance(User $me, Carbon $since): Collection
    {
        return MaintenanceLog::with(['user', 'task'])->where('created_at', '>=', $since)->latest('id')->limit(self::PER_KIND)->get()
            ->map(fn (MaintenanceLog $log): array => [
                'at' => $log->created_at,
                'kind' => 'maintenance',
                'actor' => $log->user?->name ?? 'Someone',
                'text' => 'did '.$log->task->name,
                'target' => $log->task->asset ?? '',
                'url' => route('maintenance.show', $log->task),
            ]);
    }

    /**
     * New work orders and their timeline entries.
     *
     * @return Collection<int, array{at: Carbon, kind: string, actor: string, text: string, target: string, url: string}>
     */
    private function workOrders(User $me, Carbon $since): Collection
    {
        $raised = WorkOrder::with('requester')->where('created_at', '>=', $since)->latest('id')->limit(self::PER_KIND)->get()
            ->map(fn (WorkOrder $order): array => [
                'at' => $order->created_at,
                'kind' => 'work_orders',
                'actor' => $order->requester?->name ?? 'Someone',
                'text' => 'raised a work order',
                'target' => "#{$order->id} {$order->title}",
                'url' => route('work-orders.show', $order),
            ]);

        $notes = WorkOrderNote::with(['user', 'workOrder:id,title'])->where('created_at', '>=', $since)->latest('id')->limit(self::PER_KIND)->get();

        return $raised->concat($notes->map(fn (WorkOrderNote $note): array => [
            'at' => $note->created_at,
            'kind' => 'work_orders',
            'actor' => $note->user?->name ?? 'Someone',
            'text' => $note->change ?? 'added a note',
            'target' => "#{$note->work_order_id} ".($note->workOrder?->title ?? ''),
            'url' => route('work-orders.show', $note->work_order_id).'#timeline',
        ]));
    }

    /**
     * Patrols finished, with what they found.
     *
     * @return Collection<int, array{at: Carbon, kind: string, actor: string, text: string, target: string, url: string}>
     */
    private function patrols(User $me, Carbon $since): Collection
    {
        return Patrol::with(['user', 'route:id,name'])->where('finished_at', '>=', $since)->latest('finished_at')->limit(self::PER_KIND)->get()
            ->map(fn (Patrol $patrol): array => [
                'at' => $patrol->finished_at,
                'kind' => 'patrols',
                'actor' => $patrol->user?->name ?? 'Someone',
                'text' => 'walked the '.($patrol->route?->name ?? 'patrol').' route'
                    .($patrol->missed_count > 0 ? ", missed {$patrol->missed_count}" : '')
                    .($patrol->problem_count > 0 ? ", found {$patrol->problem_count} ".str('problem')->plural($patrol->problem_count) : ''),
                'target' => 'patrol',
                'url' => route('patrols.show', $patrol),
            ]);
    }
}
