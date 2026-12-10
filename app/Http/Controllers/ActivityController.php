<?php

namespace App\Http\Controllers;

use App\Models\AlarmActivation;
use App\Models\ChangeRequest;
use App\Models\ContractorVisit;
use App\Models\DeliveryDiscrepancy;
use App\Models\Incident;
use App\Models\IncidentNote;
use App\Models\KbArticle;
use App\Models\LockupCheck;
use App\Models\MaintenanceLog;
use App\Models\Patrol;
use App\Models\ServiceOutage;
use App\Models\ServiceOutageUpdate;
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
 * incidents, visitors, training, maintenance, work orders, patrols, lock-ups,
 * alarms, contractors, delivery problems, changes, outages and new articles,
 * newest first. Each kind only shows to people allowed to see it, and only
 * the items they may open.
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
        'lock_ups' => ['label' => 'Lock-ups', 'permission' => 'lockups.view'],
        'alarms' => ['label' => 'Alarms', 'permission' => 'alarms.view'],
        'contractors' => ['label' => 'Contractors', 'permission' => 'contractors.view'],
        'discrepancies' => ['label' => 'Delivery problems', 'permission' => 'discrepancies.view'],
        'changes' => ['label' => 'Changes', 'permission' => 'changes.view'],
        'outages' => ['label' => 'Outages', 'permission' => 'outages.view'],
        'knowledge' => ['label' => 'Knowledge base', 'permission' => 'knowledge_base.view'],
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

    /**
     * Buildings locked up for the night, with any problems found.
     *
     * @return Collection<int, array{at: Carbon, kind: string, actor: string, text: string, target: string, url: string}>
     */
    private function lockUps(User $me, Carbon $since): Collection
    {
        return LockupCheck::with(['checkedBy', 'building:id,name'])->where('checked_at', '>=', $since)->latest('checked_at')->limit(self::PER_KIND)->get()
            ->map(fn (LockupCheck $check): array => [
                'at' => $check->checked_at,
                'kind' => 'lock_ups',
                'actor' => $check->checkedBy?->name ?? 'Someone',
                'text' => 'locked up'.($check->alarm_set ? '' : ' without setting the alarm')
                    .($check->problems > 0 ? ", found {$check->problems} ".str('problem')->plural($check->problems) : ''),
                'target' => $check->building?->name ?? 'building',
                'url' => route('lock-up.show', $check),
            ]);
    }

    /**
     * Intruder alarms going off.
     *
     * @return Collection<int, array{at: Carbon, kind: string, actor: string, text: string, target: string, url: string}>
     */
    private function alarms(User $me, Carbon $since): Collection
    {
        return AlarmActivation::with('building:id,name')->where('activated_at', '>=', $since)->latest('activated_at')->limit(self::PER_KIND)->get()
            ->map(fn (AlarmActivation $alarm): array => [
                'at' => $alarm->activated_at,
                'kind' => 'alarms',
                'actor' => 'The alarm',
                'text' => 'went off'.($alarm->zone ? " in {$alarm->zone}" : '').' ('.mb_strtolower($alarm->causeLabel()).')',
                'target' => $alarm->building?->name ?? 'building',
                'url' => route('alarms.index', ['building' => $alarm->building_id]),
            ]);
    }

    /**
     * Contractors signing in and out.
     *
     * @return Collection<int, array{at: Carbon, kind: string, actor: string, text: string, target: string, url: string}>
     */
    private function contractors(User $me, Carbon $since): Collection
    {
        $visits = ContractorVisit::with('building:id,name')
            ->where(fn (Builder $query) => $query->where('signed_in_at', '>=', $since)->orWhere('signed_out_at', '>=', $since))
            ->latest('id')->limit(self::PER_KIND)->get();

        return $visits->flatMap(fn (ContractorVisit $visit): array => array_values(array_filter([
            $visit->signed_in_at?->gte($since) ? [
                'at' => $visit->signed_in_at, 'kind' => 'contractors', 'actor' => "{$visit->contact_name} ({$visit->company})",
                'text' => "signed in ({$visit->work})", 'target' => $visit->building?->name ?? ($visit->location ?? ''),
                'url' => route('contractors.index', ['tab' => 'all']),
            ] : null,
            $visit->signed_out_at?->gte($since) ? [
                'at' => $visit->signed_out_at, 'kind' => 'contractors', 'actor' => "{$visit->contact_name} ({$visit->company})",
                'text' => 'signed out', 'target' => $visit->building?->name ?? ($visit->location ?? ''),
                'url' => route('contractors.index', ['tab' => 'all']),
            ] : null,
        ])));
    }

    /**
     * Short, damaged or wrong deliveries logged.
     *
     * @return Collection<int, array{at: Carbon, kind: string, actor: string, text: string, target: string, url: string}>
     */
    private function discrepancies(User $me, Carbon $since): Collection
    {
        return DeliveryDiscrepancy::with(['recordedBy', 'supplier:id,name'])->where('created_at', '>=', $since)->latest('id')->limit(self::PER_KIND)->get()
            ->map(fn (DeliveryDiscrepancy $discrepancy): array => [
                'at' => $discrepancy->created_at,
                'kind' => 'discrepancies',
                'actor' => $discrepancy->recordedBy?->name ?? 'Someone',
                'text' => 'logged '.mb_strtolower(DeliveryDiscrepancy::KINDS[$discrepancy->kind] ?? $discrepancy->kind).': '.$discrepancy->item,
                'target' => $discrepancy->supplier?->name ?? 'supplier',
                'url' => route('discrepancies.edit', $discrepancy),
            ]);
    }

    /**
     * Change requests raised, decided and closed.
     *
     * @return Collection<int, array{at: Carbon, kind: string, actor: string, text: string, target: string, url: string}>
     */
    private function changes(User $me, Carbon $since): Collection
    {
        $changes = ChangeRequest::with(['requestedBy', 'decidedBy'])
            ->where(fn (Builder $query) => $query->where('created_at', '>=', $since)->orWhere('decided_at', '>=', $since)->orWhere('closed_at', '>=', $since))
            ->latest('id')->limit(self::PER_KIND)->get();
        $closed = ['done' => 'was done', 'rolled_back' => 'was rolled back', 'cancelled' => 'was cancelled'];

        return $changes->flatMap(fn (ChangeRequest $change): array => array_values(array_filter([
            $change->created_at->gte($since) ? [
                'at' => $change->created_at, 'kind' => 'changes', 'actor' => $change->requestedBy?->name ?? 'Someone',
                'text' => 'raised '.($change->kind === 'standard' ? 'a standard change' : 'a change')." to {$change->system}",
                'target' => "{$change->reference()} {$change->title}", 'url' => route('changes.show', $change),
            ] : null,
            $change->decided_by_id !== null && $change->decided_at?->gte($since) ? [
                'at' => $change->decided_at, 'kind' => 'changes', 'actor' => $change->decidedBy?->name ?? 'Someone',
                'text' => $change->status === 'rejected' ? 'rejected' : 'approved',
                'target' => "{$change->reference()} {$change->title}", 'url' => route('changes.show', $change),
            ] : null,
            isset($closed[$change->status]) && $change->closed_at?->gte($since) ? [
                'at' => $change->closed_at, 'kind' => 'changes', 'actor' => $change->reference(),
                'text' => $closed[$change->status],
                'target' => $change->title, 'url' => route('changes.show', $change),
            ] : null,
        ])));
    }

    /**
     * Systems going down, updates posted and outages resolved.
     *
     * @return Collection<int, array{at: Carbon, kind: string, actor: string, text: string, target: string, url: string}>
     */
    private function outages(User $me, Carbon $since): Collection
    {
        $outages = ServiceOutage::with('reportedBy')
            ->where(fn (Builder $query) => $query->where('started_at', '>=', $since)->orWhere('resolved_at', '>=', $since))
            ->latest('id')->limit(self::PER_KIND)->get();

        $events = $outages->flatMap(fn (ServiceOutage $outage): array => array_values(array_filter([
            $outage->started_at->gte($since) ? [
                'at' => $outage->started_at, 'kind' => 'outages', 'actor' => $outage->service,
                'text' => ($outage->initial_impact ?? $outage->impact) === 'down' ? 'went down' : 'slowed down', 'target' => $outage->summary,
                'url' => route('outages.show', $outage),
            ] : null,
            $outage->resolved_at?->gte($since) ? [
                'at' => $outage->resolved_at, 'kind' => 'outages', 'actor' => $outage->service,
                'text' => 'is back up', 'target' => $outage->summary,
                'url' => route('outages.show', $outage),
            ] : null,
        ])));

        $updates = ServiceOutageUpdate::with('postedBy')->where('created_at', '>=', $since)->latest('id')->limit(self::PER_KIND)->get();
        $services = ServiceOutage::whereKey($updates->pluck('service_outage_id')->unique()->all())->pluck('service', 'id');

        return $events->concat($updates->map(fn (ServiceOutageUpdate $update): array => [
            'at' => $update->created_at,
            'kind' => 'outages',
            'actor' => $update->postedBy?->name ?? 'Someone',
            'text' => 'posted an update',
            'target' => $services[$update->service_outage_id] ?? 'outage',
            'url' => route('outages.show', $update->service_outage_id),
        ]));
    }

    /**
     * Knowledge base articles published.
     *
     * @return Collection<int, array{at: Carbon, kind: string, actor: string, text: string, target: string, url: string}>
     */
    private function knowledge(User $me, Carbon $since): Collection
    {
        return KbArticle::published()->with('author')->where('published_at', '>=', $since)->latest('published_at')->limit(self::PER_KIND)->get()
            ->map(fn (KbArticle $article): array => [
                'at' => $article->published_at,
                'kind' => 'knowledge',
                'actor' => $article->author?->name ?? 'Someone',
                'text' => 'published an article',
                'target' => $article->title,
                'url' => route('kb.show', $article),
            ]);
    }
}
