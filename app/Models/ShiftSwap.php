<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Someone offering one of their shifts: open until a colleague takes it,
 * then waiting for a rota planner, who approves it (the shift moves to
 * the colleague) or declines it.
 */
#[Fillable(['shift_id', 'from_user_id', 'offered_to_id', 'taken_by_id', 'reason', 'status', 'decided_by_id', 'decided_at', 'decision_note'])]
class ShiftSwap extends Model
{
    /** @var array<string, string> */
    public const STATUSES = [
        'offered' => 'Offered',
        'taken' => 'Taken, waiting for approval',
        'approved' => 'Approved',
        'declined' => 'Declined',
        'cancelled' => 'Cancelled',
    ];

    /** Statuses that still hold the shift. */
    public const OPEN = ['offered', 'taken'];

    /** How far ahead someone can pick a shift to offer, in days. */
    public const OFFER_DAYS = 60;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['shift_id' => 'integer', 'from_user_id' => 'integer', 'offered_to_id' => 'integer', 'taken_by_id' => 'integer', 'decided_by_id' => 'integer', 'decided_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Shift, $this>
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function from(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function offeredTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'offered_to_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function takenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'taken_by_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by_id');
    }

    /**
     * @param  Builder<ShiftSwap>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', self::OPEN);
    }

    /**
     * Whether $person could take this offer: it is still open, not theirs,
     * meant for them (or anyone), and the shift hasn't started.
     */
    public function canBeTakenBy(User $person): bool
    {
        return $this->status === 'offered' && $this->from_user_id !== $person->id
            && ($this->offered_to_id === null || $this->offered_to_id === $person->id)
            && $this->shift !== null && $this->shift->starts_at->isFuture();
    }
}
