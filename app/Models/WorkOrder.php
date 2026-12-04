<?php

namespace App\Models;

use Database\Factories\WorkOrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A one-off job, such as a repair or an install: where, who does it, by when,
 * a checklist and a timeline. It can come from a maintenance task or an incident.
 */
#[Fillable(['title', 'description', 'building_id', 'location', 'priority', 'status', 'assignee_id', 'requested_by_id', 'due_on', 'maintenance_task_id', 'incident_id', 'completed_at', 'equipment_id'])]
class WorkOrder extends Model
{
    /** @use HasFactory<WorkOrderFactory> */
    use HasFactory;

    public const PRIORITIES = ['low' => 'Low', 'normal' => 'Normal', 'high' => 'High', 'urgent' => 'Urgent'];

    public const STATUSES = ['open' => 'Open', 'scheduled' => 'Scheduled', 'in_progress' => 'In progress', 'done' => 'Done', 'cancelled' => 'Cancelled'];

    /** Statuses that still need work. */
    public const ACTIVE_STATUSES = ['open', 'scheduled', 'in_progress'];

    public const TABS = ['active' => 'To do', 'mine' => 'Assigned to me', 'done' => 'Done', 'all' => 'All'];

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'building_id' => 'integer',
            'equipment_id' => 'integer',
            'assignee_id' => 'integer',
            'requested_by_id' => 'integer',
            'maintenance_task_id' => 'integer',
            'incident_id' => 'integer',
            'due_on' => 'date',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Equipment, $this>
     */
    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }

    /**
     * @return BelongsTo<Building, $this>
     */
    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_id');
    }

    /**
     * @return BelongsTo<MaintenanceTask, $this>
     */
    public function maintenanceTask(): BelongsTo
    {
        return $this->belongsTo(MaintenanceTask::class);
    }

    /**
     * @return BelongsTo<Incident, $this>
     */
    public function incident(): BelongsTo
    {
        return $this->belongsTo(Incident::class);
    }

    /**
     * @return HasMany<WorkOrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(WorkOrderItem::class)->orderBy('position')->orderBy('id');
    }

    /**
     * What was bought for this job.
     *
     * @return HasMany<PurchaseOrder, $this>
     */
    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class)->orderBy('id');
    }

    /**
     * Parts taken out of stock for this job, and any returned.
     *
     * @return HasMany<StockMovement, $this>
     */
    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class)->orderBy('id');
    }

    /**
     * The parts used, net of returns, one row per item: how many, what they
     * cost at the item's price, and the warehouse they last came from.
     *
     * @return list<array{item: StockItem, quantity: int, cost_cents: int|null, warehouse_id: int}>
     */
    public function partsUsed(): array
    {
        $rows = [];
        foreach ($this->stockMovements()->with('item')->get() as $movement) {
            if ($movement->item === null) {
                continue;
            }
            $row = $rows[$movement->stock_item_id] ?? ['item' => $movement->item, 'quantity' => 0, 'cost_cents' => null, 'warehouse_id' => $movement->warehouse_id];
            $row['quantity'] -= $movement->change;
            if ($movement->kind === 'out') {
                $row['warehouse_id'] = $movement->warehouse_id;
            }
            $rows[$movement->stock_item_id] = $row;
        }

        return array_values(array_map(function (array $row): array {
            $row['cost_cents'] = $row['item']->unit_price_cents === null ? null : $row['item']->unit_price_cents * $row['quantity'];

            return $row;
        }, array_filter($rows, fn (array $row): bool => $row['quantity'] > 0)));
    }

    /**
     * @return HasMany<WorkOrderNote, $this>
     */
    public function notes(): HasMany
    {
        return $this->hasMany(WorkOrderNote::class)->orderBy('id');
    }

    /**
     * @param  Builder<WorkOrder>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereIn('status', self::ACTIVE_STATUSES);
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE_STATUSES, true);
    }

    public function isOverdue(): bool
    {
        return $this->isActive() && $this->due_on !== null && $this->due_on->lt(today());
    }

    /**
     * Planners, or whoever it is assigned to, may move it along and tick the checklist.
     */
    public function canBeWorkedBy(User $person): bool
    {
        return $person->hasPermission('work_orders.edit') || ($this->assignee_id !== null && $this->assignee_id === $person->id);
    }

    /**
     * Changes status, priority, assignee or due date, and logs each change on
     * the timeline. Finishing one that came from a maintenance task logs that
     * task as done today.
     *
     * @param  array<string, mixed>  $changes
     * @return list<string> what changed, in words
     */
    public function applyChanges(array $changes, User $actor): array
    {
        $said = [];
        $names = fn (?int $id): string => $id === null ? 'nobody' : (User::find($id)?->name ?? 'someone');

        foreach ($changes as $field => $value) {
            $old = $this->{$field};
            if ($field === 'assignee_id') {
                $value = $value === null || $value === '' ? null : (int) $value;
            }
            if ($field === 'due_on') {
                $old = $old?->toDateString();
                $value = $value === null || $value === '' ? null : (string) $value;
            }
            if ($old === $value) {
                continue;
            }

            $said[] = match ($field) {
                'status' => 'changed the status from '.(self::STATUSES[$old] ?? $old).' to '.(self::STATUSES[$value] ?? $value),
                'priority' => 'changed the priority from '.(self::PRIORITIES[$old] ?? $old).' to '.(self::PRIORITIES[$value] ?? $value),
                'assignee_id' => $value === null ? 'unassigned '.$names($old) : 'assigned it to '.$names($value),
                'due_on' => $value === null ? 'removed the due date' : 'set the due date to '.Carbon::parse($value)->format('j M Y'),
                default => "changed the {$field}",
            };
            $this->{$field} = $value;
        }

        if ($said === []) {
            return [];
        }

        $finished = $this->isDirty('status') && $this->status === 'done';
        if ($this->isDirty('status')) {
            $this->completed_at = in_array($this->status, ['done', 'cancelled'], true) ? now() : null;
        }
        $this->save();

        foreach ($said as $change) {
            $this->notes()->create(['user_id' => $actor->id, 'change' => $change]);
        }

        if ($finished && $this->maintenanceTask !== null) {
            $this->maintenanceTask->markDone(today(), $actor, "Work order #{$this->id}");
        }

        return $said;
    }
}
