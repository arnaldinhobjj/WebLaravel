<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A request to view or copy CCTV footage, and what became of it.
 */
#[Fillable(['requested_by_id', 'requester_name', 'reason', 'cameras', 'footage_from', 'footage_to', 'details', 'status', 'decided_by_id', 'decided_at', 'decision_note', 'released_to', 'release_method', 'released_at', 'keep_until', 'copy_deleted_at'])]
class CctvRequest extends Model
{
    public const REASONS = [
        'incident' => 'Incident on site',
        'police' => 'Police request',
        'subject_access' => 'Subject access request',
        'insurance' => 'Insurance claim',
        'investigation' => 'Internal investigation',
    ];

    public const STATUSES = [
        'pending' => 'Waiting for a decision',
        'approved' => 'Approved',
        'refused' => 'Refused',
        'released' => 'Released',
        'closed' => 'Copy deleted',
    ];

    public const METHODS = [
        'viewed' => 'Viewed on site only',
        'usb' => 'Encrypted USB stick',
        'link' => 'Secure download link',
        'disc' => 'Disc',
    ];

    public const TABS = ['open' => 'Open', 'released' => 'Copies held', 'all' => 'All'];

    /** Days the recorder keeps footage before it is overwritten. */
    public const RECORDER_DAYS = 31;

    /** The longest stretch of footage one request can ask for. */
    public const MAX_SPAN_HOURS = 24;

    /** How long a released copy is kept, unless the manager says otherwise. */
    public const KEEP_DAYS = 90;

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
            'requested_by_id' => 'integer', 'decided_by_id' => 'integer',
            'footage_from' => 'datetime', 'footage_to' => 'datetime', 'decided_at' => 'datetime', 'released_at' => 'datetime',
            'keep_until' => 'date', 'copy_deleted_at' => 'datetime',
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
     * Managers see every request; everyone else only their own.
     *
     * @param  Builder<CctvRequest>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (! $user->hasPermission('cctv.manage')) {
            $query->where('requested_by_id', $user->id);
        }
    }

    /**
     * @param  Builder<CctvRequest>  $query
     */
    public function scopeInTab(Builder $query, string $tab): void
    {
        match ($tab) {
            'open' => $query->whereIn('status', ['pending', 'approved']),
            'released' => $query->where('status', 'released'),
            default => null,
        };
    }

    public function isVisibleTo(User $user): bool
    {
        return $user->hasPermission('cctv.manage') || $this->requested_by_id === $user->id;
    }

    /**
     * A released copy kept past the date it should have been deleted.
     */
    public function isKeptTooLong(): bool
    {
        return $this->status === 'released' && $this->keep_until !== null && $this->keep_until->lt(today());
    }

    public function reasonLabel(): string
    {
        return self::REASONS[$this->reason] ?? $this->reason;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
