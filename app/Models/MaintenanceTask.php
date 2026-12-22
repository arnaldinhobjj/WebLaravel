<?php

namespace App\Models;

use Database\Factories\MaintenanceTaskFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Recurring maintenance, such as "Test the fire alarm" every 7 days.
 * Marking it done logs it and moves the next due date on.
 */
#[Fillable(['name', 'asset', 'every_days', 'next_due_on', 'last_done_on', 'assignee_id', 'instructions', 'building_id', 'equipment_id'])]
class MaintenanceTask extends Model
{
    /** @use HasFactory<MaintenanceTaskFactory> */
    use HasFactory;

    /** Tasks due within this many days show as "due soon". */
    public const DUE_SOON_DAYS = 7;

    /** Common intervals offered in the form, in days. */
    public const INTERVALS = [1 => 'Daily', 7 => 'Weekly', 14 => 'Every 2 weeks', 30 => 'Monthly', 91 => 'Quarterly', 182 => 'Every 6 months', 365 => 'Yearly'];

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
            'every_days' => 'integer',
            'assignee_id' => 'integer',
            'building_id' => 'integer',
            'equipment_id' => 'integer',
            'next_due_on' => 'date',
            'last_done_on' => 'date',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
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
     * @return HasMany<MaintenanceLog, $this>
     */
    public function logs(): HasMany
    {
        return $this->hasMany(MaintenanceLog::class)->orderByDesc('done_on')->orderByDesc('id');
    }

    /**
     * @return 'overdue'|'today'|'soon'|'later'
     */
    public function state(): string
    {
        return match (true) {
            $this->next_due_on->lt(today()) => 'overdue',
            $this->next_due_on->isSameDay(today()) => 'today',
            $this->next_due_on->lte(today()->addDays(self::DUE_SOON_DAYS)) => 'soon',
            default => 'later',
        };
    }

    public function intervalLabel(): string
    {
        return self::INTERVALS[$this->every_days] ?? "Every {$this->every_days} days";
    }

    /**
     * Whether this person may mark the task done: planners, or whoever it is assigned to.
     */
    public function canBeDoneBy(User $person): bool
    {
        return $person->hasPermission('maintenance.edit') || ($this->assignee_id !== null && $this->assignee_id === $person->id);
    }

    /**
     * Logs that the task was done on $doneOn and sets the next due date from it.
     * The same person logging the same day again within a minute (a double
     * click or a resubmitted form) gets the first log back, not a second one.
     */
    public function markDone(Carbon $doneOn, User $by, ?string $note = null): MaintenanceLog
    {
        return $this->getConnection()->transaction(function () use ($doneOn, $by, $note): MaintenanceLog {
            // Re-read under the lock: someone may have logged it since this
            // copy was loaded, and the next due date must build on theirs.
            $locked = self::whereKey($this->id)->lockForUpdate()->firstOrFail();
            $this->setRawAttributes($locked->getAttributes(), true);

            $justLogged = $this->logs()->where('user_id', $by->id)->whereDate('done_on', $doneOn)
                ->where('created_at', '>=', now()->subMinute())->latest('id')->first();
            if ($justLogged !== null) {
                return $justLogged;
            }

            $log = $this->logs()->create(['user_id' => $by->id, 'done_on' => $doneOn, 'due_on' => $this->next_due_on, 'note' => $note]);

            if ($this->last_done_on === null || $doneOn->gte($this->last_done_on)) {
                $this->update(['last_done_on' => $doneOn, 'next_due_on' => $doneOn->copy()->addDays($this->every_days)]);
            }

            return $log;
        });
    }
}
