<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A planned change to a system. Standard changes are routine and low risk,
 * so they are approved as soon as they are asked for; normal and emergency
 * changes wait for someone other than the requester to approve them. Once
 * the window has started, the change is closed as done or rolled back.
 */
#[Fillable(['title', 'system', 'kind', 'description', 'reason', 'risk', 'impact', 'rollback_plan', 'starts_at', 'ends_at', 'requested_by_id', 'status', 'decided_by_id', 'decided_at', 'decision_note', 'closed_at', 'outcome_note'])]
class ChangeRequest extends Model
{
    public const KINDS = ['standard' => 'Standard (pre-approved)', 'normal' => 'Normal', 'emergency' => 'Emergency'];

    public const RISKS = ['low' => 'Low', 'medium' => 'Medium', 'high' => 'High'];

    public const STATUSES = ['pending' => 'Waiting for approval', 'approved' => 'Approved', 'rejected' => 'Rejected', 'done' => 'Done', 'rolled_back' => 'Rolled back', 'cancelled' => 'Cancelled'];

    public const OPEN = ['pending', 'approved'];

    public const TABS = ['upcoming' => 'Approved', 'pending' => 'To approve', 'past' => 'Closed', 'mine' => 'Mine'];

    /**
     * How far back an emergency change may have started when it is logged.
     */
    public const EMERGENCY_LOOKBACK_DAYS = 7;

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
            'requested_by_id' => 'integer',
            'decided_by_id' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'decided_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by_id');
    }

    /**
     * Open changes whose window overlaps the given one.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOverlapping(Builder $query, CarbonInterface $starts, CarbonInterface $ends): void
    {
        $query->whereIn('status', self::OPEN)->where('starts_at', '<', $ends)->where('ends_at', '>', $starts);
    }

    public function reference(): string
    {
        return 'CHG-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }

    public function riskLabel(): string
    {
        return self::RISKS[$this->risk] ?? $this->risk;
    }

    public function statusLabel(): string
    {
        if ($this->status === 'approved' && $this->isUnderway()) {
            return 'Under way';
        }

        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }

    public function isUnderway(): bool
    {
        return $this->status === 'approved' && ! $this->starts_at->isFuture() && $this->ends_at->isFuture();
    }

    /**
     * Approved, the window is over, and nobody has said how it went.
     */
    public function isWaitingToBeClosed(): bool
    {
        return $this->status === 'approved' && $this->ends_at->isPast();
    }

    /**
     * Still waiting for approval although it should already have started.
     */
    public function isLateForApproval(): bool
    {
        return $this->status === 'pending' && $this->starts_at->isPast();
    }

    public function window(): string
    {
        return $this->starts_at->isSameDay($this->ends_at)
            ? $this->starts_at->format('D j M Y, H:i').'–'.$this->ends_at->format('H:i')
            : $this->starts_at->format('D j M Y H:i').' – '.$this->ends_at->format('D j M Y H:i');
    }

    /**
     * Other open changes at the same time, same system first.
     *
     * @return Collection<int, self>
     */
    public function clashes(): Collection
    {
        return self::query()->overlapping($this->starts_at, $this->ends_at)->whereKeyNot($this->id)->orderBy('starts_at')->get()
            ->sortBy(fn (self $other): int => mb_strtolower($other->system) === mb_strtolower($this->system) ? 0 : 1)->values();
    }

    public function mayBeDecidedBy(User $user): bool
    {
        return $this->status === 'pending' && $user->hasPermission('changes.manage') && $this->requested_by_id !== $user->id;
    }

    public function mayBeClosedBy(User $user): bool
    {
        return $user->hasPermission('changes.manage') || $this->requested_by_id === $user->id;
    }
}
