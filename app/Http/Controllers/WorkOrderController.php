<?php

namespace App\Http\Controllers;

use App\Models\Building;
use App\Models\Equipment;
use App\Models\Incident;
use App\Models\MaintenanceTask;
use App\Models\StockItem;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WorkOrder;
use App\Models\WorkOrderItem;
use App\Support\CurrentUser;
use App\Support\Like;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Work orders: anyone may raise one; planners assign and schedule them; the
 * person a job is assigned to works through its checklist and closes it.
 */
class WorkOrderController extends Controller
{
    public const PER_PAGE = 25;

    /** The most checklist steps a work order can have. */
    public const MAX_ITEMS = 50;

    public function index(Request $request): View
    {
        $me = CurrentUser::get();
        $tab = array_key_exists($chosen = (string) $request->string('tab'), WorkOrder::TABS) ? $chosen : 'active';
        $filters = [
            'building' => ctype_digit($building = (string) $request->string('building')) ? $building : '',
            'priority' => array_key_exists($priority = (string) $request->string('priority'), WorkOrder::PRIORITIES) ? $priority : '',
            'q' => trim((string) $request->string('q')),
        ];

        $filtered = fn (): Builder => WorkOrder::query()
            ->when($filters['building'] !== '', fn (Builder $query) => $query->where('building_id', (int) $filters['building']))
            ->when($filters['priority'] !== '', fn (Builder $query) => $query->where('priority', $filters['priority']))
            ->when($filters['q'] !== '', function (Builder $query) use ($filters): void {
                $like = Like::contains(mb_strtolower($filters['q']));
                $query->where(fn (Builder $match) => $match->whereRaw('lower(title) like ? escape \'!\'', [$like])->orWhereRaw('lower(location) like ? escape \'!\'', [$like]));
            });
        $inTab = fn (Builder $query, string $key): Builder => match ($key) {
            'active' => $query->active(),
            'mine' => $query->active()->where('assignee_id', $me->id),
            'done' => $query->whereIn('status', ['done', 'cancelled']),
            default => $query,
        };

        $orders = $inTab($filtered(), $tab)->with(['building', 'assignee'])->withCount(['items', 'items as done_items_count' => fn (Builder $query) => $query->whereNotNull('done_at')]);
        $orders = $tab === 'done'
            ? $orders->orderByDesc('completed_at')->orderByDesc('id')
            : $orders->orderByRaw('case when due_on is null then 1 else 0 end')->orderBy('due_on')->orderByDesc('id');

        return view('work-orders.index', [
            'me' => $me,
            'orders' => $orders->paginate(self::PER_PAGE)->withQueryString(),
            'counts' => collect(WorkOrder::TABS)->map(fn (string $label, string $key): int => $inTab($filtered(), $key)->count()),
            'overdue' => $filtered()->active()->where('due_on', '<', today())->count(),
            'tab' => $tab,
            'filters' => $filters,
            'buildings' => Building::orderBy('name')->get(['id', 'name', 'code']),
        ]);
    }

    /**
     * The form, filled in from a maintenance task or an incident when one is given.
     */
    public function create(Request $request): View
    {
        $me = CurrentUser::get();
        $order = new WorkOrder(['priority' => 'normal', 'building_id' => ctype_digit($building = (string) $request->string('building')) ? (int) $building : null]);

        if (ctype_digit($taskId = (string) $request->string('maintenance_task')) && ($task = MaintenanceTask::find((int) $taskId)) !== null) {
            $order->fill(['title' => $task->name, 'building_id' => $task->building_id, 'location' => $task->asset, 'maintenance_task_id' => $task->id, 'description' => $task->instructions]);
        }
        if (ctype_digit($incidentId = (string) $request->string('incident')) && ($incident = Incident::find((int) $incidentId)) !== null && $incident->isVisibleTo($me)) {
            $order->fill(['title' => "Follow-up: {$incident->title}", 'building_id' => $incident->building_id, 'location' => $incident->location, 'incident_id' => $incident->id]);
        }

        if ($me->can('equipment.view') && ctype_digit($equipmentId = (string) $request->string('equipment')) && ($equipment = Equipment::find((int) $equipmentId)) !== null) {
            $order->fill(['title' => "Repair: {$equipment->name}", 'building_id' => $equipment->building_id, 'location' => $equipment->location, 'equipment_id' => $equipment->id]);
        }

        return view('work-orders.form', $this->formData($order));
    }

    public function store(Request $request): RedirectResponse
    {
        $me = CurrentUser::get();
        $data = $request->validate($this->rules() + [
            'checklist' => ['nullable', 'string', 'max:10000'],
            'maintenance_task_id' => ['nullable', 'integer', Rule::exists(MaintenanceTask::class, 'id')],
            'incident_id' => ['nullable', 'integer', Rule::exists(Incident::class, 'id')],
            'equipment_id' => ['nullable', 'integer', Rule::exists(Equipment::class, 'id')],
        ]);

        if (isset($data['incident_id']) && ! Incident::find($data['incident_id'])->isVisibleTo($me)) {
            unset($data['incident_id']);
        }
        if (! $me->hasPermission('work_orders.edit')) {
            unset($data['assignee_id']);
        }

        $order = WorkOrder::create(collect($data)->except('checklist')->all() + ['requested_by_id' => $me->id, 'status' => 'open']);
        foreach ($this->checklistLines($data['checklist'] ?? null) as $position => $label) {
            $order->items()->create(['label' => $label, 'position' => $position]);
        }

        return redirect()->route('work-orders.show', $order)->with('status', "Work order #{$order->id} raised.");
    }

    public function show(WorkOrder $order): View
    {
        $me = CurrentUser::get();
        $canWork = $order->canBeWorkedBy($me);

        return view('work-orders.show', [
            'order' => $order->load(['building', 'assignee', 'requester', 'maintenanceTask', 'incident', 'equipment', 'items.doneBy', 'notes.user']),
            'me' => $me,
            'canWork' => $canWork,
            'canNote' => $canWork || $order->requested_by_id === $me->id,
            'incidentVisible' => $order->incident !== null && $me->can('incidents.view') && $order->incident->isVisibleTo($me),
            'parts' => $me->can('stock.view') ? $order->partsUsed() : null,
            'canTakeParts' => $canWork && $me->can('stock.view') && $order->isActive(),
            'stockItems' => $canWork && $me->can('stock.view') && $order->isActive() ? StockItem::withOnHand()->orderBy('name')->get(['id', 'name', 'sku', 'unit'])->filter(fn (StockItem $item): bool => (int) $item->on_hand > 0)->values() : collect(),
            'warehouses' => $me->can('stock.view') ? Warehouse::orderBy('name')->get(['id', 'name', 'code']) : collect(),
        ]);
    }

    public function edit(WorkOrder $order): View
    {
        return view('work-orders.form', $this->formData($order));
    }

    /**
     * The details, with priority, assignee and due date changes logged on the timeline.
     */
    public function update(Request $request, WorkOrder $order): RedirectResponse
    {
        $data = $request->validate($this->rules(editing: true));

        $order->update(collect($data)->only(['title', 'description', 'building_id', 'location'])->all());
        $order->applyChanges(collect($data)->only(['priority', 'assignee_id', 'due_on'])->all(), CurrentUser::get());

        return redirect()->route('work-orders.show', $order)->with('status', 'Saved.');
    }

    /**
     * Moves the job along: scheduled, in progress, done or cancelled.
     */
    public function updateStatus(Request $request, WorkOrder $order): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($order->canBeWorkedBy($me), 403);

        $data = $request->validate(['status' => ['required', Rule::in(array_keys(WorkOrder::STATUSES))]]);
        $wasLinkedTask = $order->maintenanceTask;
        $changed = $order->applyChanges($data, $me);

        $message = $changed === [] ? 'Nothing changed.' : 'Status changed to '.WorkOrder::STATUSES[$order->status].'.';
        if ($changed !== [] && $order->status === 'done' && $wasLinkedTask !== null) {
            $message .= " {$wasLinkedTask->name} is logged as done.";
        }

        return back()->with('status', $message);
    }

    public function storeItem(Request $request, WorkOrder $order): RedirectResponse
    {
        abort_unless($order->canBeWorkedBy(CurrentUser::get()), 403);
        $data = $request->validate(['label' => ['required', 'string', 'max:200']]);

        if ($order->items()->count() >= self::MAX_ITEMS) {
            return back()->withErrors(['label' => 'A work order can have at most '.self::MAX_ITEMS.' checklist steps.']);
        }

        $order->items()->create(['label' => $data['label'], 'position' => (int) $order->items()->max('position') + 1]);

        return redirect()->to(route('work-orders.show', $order).'#checklist');
    }

    /**
     * Ticks a checklist step off, or back on.
     */
    public function toggleItem(WorkOrder $order, WorkOrderItem $item): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($item->work_order_id === $order->id, 404);
        abort_unless($order->canBeWorkedBy($me), 403);

        $item->update($item->done_at === null ? ['done_at' => now(), 'done_by_id' => $me->id] : ['done_at' => null, 'done_by_id' => null]);

        return redirect()->to(route('work-orders.show', $order).'#checklist');
    }

    public function storeNote(Request $request, WorkOrder $order): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($order->canBeWorkedBy($me) || $order->requested_by_id === $me->id, 403);

        $data = $request->validate(['body' => ['required', 'string', 'max:10000']]);
        $order->notes()->create(['user_id' => $me->id, 'body' => $data['body']]);
        $order->touch();

        return redirect()->to(route('work-orders.show', $order).'#timeline')->with('status', 'Note added.');
    }

    /**
     * Takes parts out of a warehouse for this job, noted on its timeline.
     */
    public function takeParts(Request $request, WorkOrder $order): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($order->canBeWorkedBy($me) && $me->can('stock.view') && $order->isActive(), 403);

        $data = $request->validate([
            'stock_item_id' => ['required', 'integer', Rule::exists(StockItem::class, 'id')],
            'warehouse_id' => ['required', 'integer', Rule::exists(Warehouse::class, 'id')],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
        ]);

        $item = StockItem::findOrFail($data['stock_item_id']);
        $movement = $item->record('out', (int) $data['warehouse_id'], (int) $data['quantity'], null, "Work order #{$order->id}: {$order->title}", $me, $order->id);
        $order->notes()->create(['user_id' => $me->id, 'change' => str("took {$movement->quantity} {$item->unit} of {$item->name} from {$movement->warehouse->name}")->limit(250)->value()]);

        return redirect()->to(route('work-orders.show', $order).'#parts')->with('status', "Took {$movement->quantity} {$item->unit} of {$item->name}.");
    }

    /**
     * Puts unused parts back into a warehouse.
     */
    public function returnParts(Request $request, WorkOrder $order): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($order->canBeWorkedBy($me) && $me->can('stock.view'), 403);

        $data = $request->validate([
            'stock_item_id' => ['required', 'integer'],
            'warehouse_id' => ['required', 'integer', Rule::exists(Warehouse::class, 'id')],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
        ]);

        $used = collect($order->partsUsed())->firstWhere('item.id', (int) $data['stock_item_id']);
        abort_if($used === null, 404);
        if ($data['quantity'] > $used['quantity']) {
            return back()->withErrors(['return' => "Only {$used['quantity']} {$used['item']->unit} of {$used['item']->name} were taken for this job."]);
        }

        $movement = $used['item']->record('in', (int) $data['warehouse_id'], (int) $data['quantity'], null, "Returned from work order #{$order->id}", $me, $order->id);
        $order->notes()->create(['user_id' => $me->id, 'change' => str("returned {$movement->quantity} {$used['item']->unit} of {$used['item']->name} to {$movement->warehouse->name}")->limit(250)->value()]);

        return redirect()->to(route('work-orders.show', $order).'#parts')->with('status', "Returned {$movement->quantity} {$used['item']->unit} of {$used['item']->name}.");
    }

    public function destroy(WorkOrder $order): RedirectResponse
    {
        $order->delete();

        return redirect()->route('work-orders.index')->with('status', "Removed work order #{$order->id}.");
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function rules(bool $editing = false): array
    {
        return [
            'title' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:10000'],
            'building_id' => ['nullable', 'integer', Rule::exists(Building::class, 'id')],
            'location' => ['nullable', 'string', 'max:120'],
            'priority' => ['required', Rule::in(array_keys(WorkOrder::PRIORITIES))],
            'assignee_id' => ['nullable', 'integer', Rule::exists(User::class, 'id')],
            'due_on' => $editing ? ['nullable', 'date_format:Y-m-d'] : ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
        ];
    }

    /**
     * One checklist step per non-empty line, at most MAX_ITEMS of them.
     *
     * @return list<string>
     */
    private function checklistLines(?string $checklist): array
    {
        return collect(preg_split('/\R/', (string) $checklist))
            ->map(fn (string $line): string => mb_substr(trim(ltrim(trim($line), '-*•[] ')), 0, 200))
            ->filter(fn (string $line): bool => $line !== '')
            ->take(self::MAX_ITEMS)
            ->values()
            ->all();
    }

    /**
     * @return array{order: WorkOrder, people: Collection<int, User>, buildings: Collection<int, Building>}
     */
    private function formData(WorkOrder $order): array
    {
        return [
            'order' => $order,
            'people' => User::orderBy('name')->get(['id', 'name']),
            'buildings' => Building::orderBy('name')->get(['id', 'name', 'code']),
        ];
    }
}
