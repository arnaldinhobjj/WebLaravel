<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * A request from someone about the data held on them. It has to be
 * answered within a month of receiving it, or of receiving proof of
 * identity when that was asked for, and can be extended once by two more
 * months for complex requests.
 */
#[Fillable(['kind', 'requester_name', 'requester_contact', 'user_id', 'received_on', 'details', 'identity_requested_on', 'identity_verified_on', 'extended_on', 'extension_reason', 'assigned_to_id', 'status', 'closed_on', 'outcome', 'logged_by_id'])]
class DataRequest extends Model
{
    public const KINDS = [
        'access' => 'A copy of their data',
        'rectification' => 'Correct their data',
        'erasure' => 'Erase their data',
        'restriction' => 'Restrict use of their data',
        'portability' => 'Move their data elsewhere',
        'objection' => 'Object to a use of their data',
    ];

    public const STATUSES = ['open' => 'Open', 'done' => 'Answered', 'refused' => 'Refused', 'withdrawn' => 'Withdrawn'];

    public const TABS = ['open' => 'Open', 'overdue' => 'Overdue', 'closed' => 'Closed'];

    /** Months a complex request can be extended by. */
    public const EXTENSION_MONTHS = 2;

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
            'user_id' => 'integer', 'assigned_to_id' => 'integer', 'logged_by_id' => 'integer',
            'received_on' => 'date', 'identity_requested_on' => 'date', 'identity_verified_on' => 'date', 'extended_on' => 'date', 'closed_on' => 'date',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function loggedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'logged_by_id');
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->where('status', 'open');
    }

    public function reference(): string
    {
        return 'DSR-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }

    public function statusLabel(): string
    {
        if ($this->isWaitingForIdentity()) {
            return 'Waiting for ID';
        }

        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    /**
     * Proof of identity was asked for and hasn't arrived, so the clock
     * hasn't started.
     */
    public function isWaitingForIdentity(): bool
    {
        return $this->isOpen() && $this->identity_requested_on !== null && $this->identity_verified_on === null;
    }

    public function isExtended(): bool
    {
        return $this->extended_on !== null;
    }

    /**
     * One month from receiving it (or the proof of identity asked for), the
     * last day of the next month when it has no matching day, plus the
     * extension. None while waiting for proof of identity.
     */
    public function dueOn(): ?CarbonInterface
    {
        if ($this->identity_requested_on !== null && $this->identity_verified_on === null) {
            return null;
        }

        $due = ($this->identity_verified_on ?? $this->received_on)->copy()->addMonthNoOverflow();

        return $this->isExtended() ? $due->addMonthsNoOverflow(self::EXTENSION_MONTHS) : $due;
    }

    public function isOverdue(): bool
    {
        $due = $this->dueOn();

        return $this->isOpen() && $due !== null && $due->lt(today());
    }

    /**
     * Whether it can still be extended: open, not extended already, and the
     * first month hasn't run out (the requester has to be told within it).
     */
    public function canBeExtended(): bool
    {
        $due = $this->dueOn();

        return $this->isOpen() && ! $this->isExtended() && $due !== null && ! $due->lt(today());
    }

    /**
     * Open requests that are past their due date. Works out the due date in
     * PHP, so callers load the open ones first.
     *
     * @return Collection<int, self>
     */
    public static function overdue(): Collection
    {
        return self::open()->get()->filter(fn (self $request): bool => $request->isOverdue())->values();
    }
}
