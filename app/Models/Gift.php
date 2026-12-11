<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A gift or hospitality someone was offered or gave. Anything worth less
 * than APPROVAL_FROM_CENTS is just noted; the rest waits for a manager. A
 * declined gift that was received has to be given back.
 */
#[Fillable(['user_id', 'direction', 'kind', 'counterparty', 'supplier_id', 'description', 'value_cents', 'occurred_on', 'reason', 'status', 'decided_by_id', 'decided_at', 'decision_note', 'given_back_on'])]
class Gift extends Model
{
    public const DIRECTIONS = ['received' => 'Offered to me', 'given' => 'Given by me'];

    public const KINDS = ['gift' => 'Gift', 'hospitality' => 'Hospitality'];

    public const STATUSES = [
        'noted' => 'Noted',
        'pending' => 'Waiting',
        'approved' => 'Approved',
        'declined' => 'Declined',
        'withdrawn' => 'Withdrawn',
    ];

    public const TABS = ['waiting' => 'To decide', 'mine' => 'Mine', 'all' => 'All'];

    /** From this value a manager has to approve it. */
    public const APPROVAL_FROM_CENTS = 5000;

    /** Days a declined gift can stay before the person is reminded to give it back. */
    public const GIVE_BACK_DAYS = 7;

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
            'user_id' => 'integer', 'supplier_id' => 'integer', 'value_cents' => 'integer', 'decided_by_id' => 'integer',
            'occurred_on' => 'date', 'decided_at' => 'datetime', 'given_back_on' => 'date',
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
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by_id');
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * Everything for those who manage gifts, otherwise only their own.
     *
     * @param  Builder<Gift>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (! $user->hasPermission('gifts.manage')) {
            $query->where('user_id', $user->id);
        }
    }

    /**
     * @param  Builder<Gift>  $query
     */
    public function scopeInTab(Builder $query, string $tab, User $me): void
    {
        match ($tab) {
            'waiting' => $query->where('status', 'pending'),
            'mine' => $query->where('user_id', $me->id),
            default => null,
        };
    }

    public static function needsApproval(int $valueCents): bool
    {
        return $valueCents >= self::APPROVAL_FROM_CENTS;
    }

    public function isVisibleTo(User $user): bool
    {
        return $this->user_id === $user->id || $user->hasPermission('gifts.manage');
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    /**
     * Someone else's waiting declaration, for a manager.
     */
    public function canBeDecidedBy(User $user): bool
    {
        return $this->isPending() && $user->hasPermission('gifts.manage') && $this->user_id !== $user->id;
    }

    /**
     * Declined after being received, and not yet given back.
     */
    public function mustBeGivenBack(): bool
    {
        return $this->status === 'declined' && $this->direction === 'received' && $this->given_back_on === null;
    }

    /**
     * Still not given back GIVE_BACK_DAYS after it was declined.
     */
    public function isGiveBackOverdue(): bool
    {
        return $this->mustBeGivenBack() && $this->decided_at !== null && $this->decided_at->lt(today()->subDays(self::GIVE_BACK_DAYS));
    }

    public function directionLabel(): string
    {
        return self::DIRECTIONS[$this->direction] ?? $this->direction;
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    /**
     * "Hospitality from Nordic Fixings" or "Gift to Brightline IT".
     */
    public function title(): string
    {
        return $this->kindLabel().($this->direction === 'received' ? ' from ' : ' to ').$this->counterparty;
    }
}
