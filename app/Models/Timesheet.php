<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Someone's hours for one week, Monday to Sunday: a draft until they send
 * it, then approved or sent back by their manager.
 */
#[Fillable(['user_id', 'week_starts_on', 'status', 'submitted_at', 'decided_by_id', 'decided_at', 'decision_note'])]
class Timesheet extends Model
{
    /** @var array<string, string> */
    public const STATUSES = [
        'draft' => 'Not sent yet',
        'submitted' => 'Waiting for approval',
        'approved' => 'Approved',
        'rejected' => 'Sent back',
    ];

    /** Most hours anyone can put down for one day. */
    public const MAX_DAY_HOURS = 24;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['user_id' => 'integer', 'week_starts_on' => 'date', 'submitted_at' => 'datetime', 'decided_by_id' => 'integer', 'decided_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<TimesheetEntry, $this>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(TimesheetEntry::class)->orderBy('worked_on');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by_id');
    }

    public function totalHours(): float
    {
        return round((float) $this->entries->sum('hours'), 2);
    }

    /**
     * Drafts and timesheets sent back can still be changed.
     */
    public function isEditable(): bool
    {
        return in_array($this->status, ['draft', 'rejected'], true);
    }

    /**
     * The person, their manager and anyone who approves timesheets.
     */
    public function isVisibleTo(User $viewer): bool
    {
        return $viewer->can('timesheets.approve') || $this->user_id === $viewer->id || in_array((int) $this->user?->manager_id, $viewer->managerIdsCovered(), true);
    }

    /**
     * Their manager or a timesheet approver decides; never the person.
     */
    public function mayBeDecidedBy(User $viewer): bool
    {
        return $this->status === 'submitted' && $this->user_id !== $viewer->id
            && ($viewer->can('timesheets.approve') || in_array((int) $this->user?->manager_id, $viewer->managerIdsCovered(), true));
    }
}
