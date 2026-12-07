<?php

namespace App\Models;

use Database\Factories\WorkPermitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A permit to work: dangerous work such as welding or entering a tank. It is
 * asked for with its precautions ticked, approved by someone else, valid for
 * a set window, and closed out once the area is safe again.
 */
#[Fillable(['type', 'title', 'building_id', 'location', 'done_by', 'starts_at', 'ends_at', 'checks', 'extra_precautions', 'status', 'requested_by_id', 'decided_by_id', 'decided_at', 'decision_note', 'closed_by_id', 'closed_at', 'close_note'])]
class WorkPermit extends Model
{
    /** @use HasFactory<WorkPermitFactory> */
    use HasFactory;

    /**
     * Each kind of permit and the precautions that must all be in place.
     *
     * @var array<string, array{label: string, checks: list<string>}>
     */
    public const TYPES = [
        'hot_work' => ['label' => 'Hot work', 'checks' => [
            'Combustibles cleared or covered within 10 m',
            'Fire extinguisher at hand',
            'Fire detection in the area isolated with the fire panel',
            'Fire watch for 60 minutes after the work stops',
        ]],
        'confined_space' => ['label' => 'Confined space', 'checks' => [
            'Atmosphere tested and safe',
            'Standby person at the entry the whole time',
            'Rescue plan and equipment in place',
            'Space isolated from pipes and power',
        ]],
        'height' => ['label' => 'Work at height', 'checks' => [
            'Platform, scaffold or harness inspected',
            'Area below cordoned off',
            'Weather and wind checked',
        ]],
        'electrical' => ['label' => 'Electrical isolation', 'checks' => [
            'Circuit isolated and locked off',
            'Tested dead at the point of work',
            'Warning notices on the isolation point',
        ]],
        'excavation' => ['label' => 'Digging', 'checks' => [
            'Drawings checked for buried services',
            'Area scanned for cables and pipes',
            'Edges protected and barriered',
        ]],
    ];

    /** @var array<string, string> */
    public const STATUSES = ['requested' => 'Waiting for approval', 'approved' => 'Approved', 'rejected' => 'Rejected', 'closed' => 'Closed', 'cancelled' => 'Cancelled'];

    /** @var array<string, string> */
    public const TABS = ['active' => 'Active now', 'coming' => 'Coming up', 'approve' => 'To approve', 'mine' => 'Mine', 'finished' => 'Finished', 'all' => 'All'];

    /** The longest a single permit may run; longer jobs get a new permit. */
    public const MAX_HOURS = 72;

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
            'building_id' => 'integer', 'requested_by_id' => 'integer', 'decided_by_id' => 'integer', 'closed_by_id' => 'integer',
            'starts_at' => 'datetime', 'ends_at' => 'datetime', 'decided_at' => 'datetime', 'closed_at' => 'datetime', 'checks' => 'array',
        ];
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
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by_id');
    }

    /**
     * Permits waiting for someone other than the person to approve them.
     *
     * @param  Builder<WorkPermit>  $query
     */
    public function scopeAwaiting(Builder $query, User $approver): void
    {
        $query->where('status', 'requested')->where(fn (Builder $other) => $other->whereNull('requested_by_id')->orWhere('requested_by_id', '!=', $approver->id));
    }

    /**
     * @param  Builder<WorkPermit>  $query
     */
    public function scopeInTab(Builder $query, string $tab, User $me): void
    {
        match ($tab) {
            'active' => $query->where('status', 'approved')->where('starts_at', '<=', now()),
            'coming' => $query->whereIn('status', ['requested', 'approved'])->where('starts_at', '>', now()),
            'approve' => $query->awaiting($me),
            'mine' => $query->where('requested_by_id', $me->id),
            'finished' => $query->whereIn('status', ['closed', 'rejected', 'cancelled']),
            default => null,
        };
    }

    /**
     * "PTW-0007", to quote on the paper copy at the work site.
     */
    public function reference(): string
    {
        return 'PTW-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type]['label'] ?? ucfirst($this->type);
    }

    public function statusLabel(): string
    {
        if ($this->isOverrun()) {
            return 'Past its end, not closed';
        }

        return $this->isActive() ? 'Active' : (self::STATUSES[$this->status] ?? ucfirst($this->status));
    }

    /**
     * Approved and inside its window: the work may go ahead.
     */
    public function isActive(): bool
    {
        return $this->status === 'approved' && $this->starts_at->lte(now()) && $this->ends_at->gt(now());
    }

    /**
     * Approved, its window is over, and nobody has closed it.
     */
    public function isOverrun(): bool
    {
        return $this->status === 'approved' && $this->ends_at->lte(now());
    }

    public function place(): string
    {
        return collect([$this->building?->label(), $this->location])->filter()->implode(' · ');
    }

    public function canBeDecidedBy(User $person): bool
    {
        return $this->status === 'requested' && $person->hasPermission('work_permits.approve') && $this->requested_by_id !== $person->id;
    }

    /**
     * The person who asked for it, whoever approved it, or anyone who edits permits.
     */
    public function canBeClosedBy(User $person): bool
    {
        return $this->status === 'approved'
            && ($this->requested_by_id === $person->id || $this->decided_by_id === $person->id || $person->hasPermission('work_permits.edit'));
    }

    /**
     * Withdrawn before the work starts.
     */
    public function canBeCancelledBy(User $person): bool
    {
        return in_array($this->status, ['requested', 'approved'], true) && $this->starts_at->gt(now())
            && ($this->requested_by_id === $person->id || $person->hasPermission('work_permits.edit'));
    }
}
