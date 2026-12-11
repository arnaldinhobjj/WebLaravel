<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An interest someone has outside their job that could clash with it: a
 * shareholding, a directorship, a second job, a relative at a supplier. A
 * manager reviews it and notes what has been put in place.
 */
#[Fillable(['user_id', 'kind', 'party', 'supplier_id', 'details', 'started_on', 'ended_on', 'reviewed_by_id', 'reviewed_at', 'review_note'])]
class InterestDeclaration extends Model
{
    public const KINDS = [
        'financial' => 'Shares or money in it',
        'director' => 'Director, partner or trustee',
        'employment' => 'Second job or consultancy',
        'family' => 'Family or close friend there',
        'other' => 'Something else',
    ];

    public const TABS = ['review' => 'To review', 'current' => 'Current', 'ended' => 'Ended', 'unconfirmed' => 'Not confirmed', 'mine' => 'Mine'];

    /** Everyone confirms their declarations are up to date this often. */
    public const CONFIRM_EVERY_DAYS = 365;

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
            'user_id' => 'integer', 'supplier_id' => 'integer', 'reviewed_by_id' => 'integer',
            'started_on' => 'date', 'ended_on' => 'date', 'reviewed_at' => 'datetime',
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
    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_id');
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * Everything for those who manage declarations, otherwise only their own.
     *
     * @param  Builder<InterestDeclaration>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (! $user->hasPermission('interests.manage')) {
            $query->where('user_id', $user->id);
        }
    }

    /**
     * Not ended, or ending today or later.
     *
     * @param  Builder<InterestDeclaration>  $query
     */
    public function scopeCurrent(Builder $query): void
    {
        $query->where(fn (Builder $query) => $query->whereNull('ended_on')->orWhereDate('ended_on', '>=', today()));
    }

    /**
     * What the person has declared in a supplier that still holds, if anything.
     */
    public static function heldBy(User $user, ?int $supplierId): ?self
    {
        return $supplierId === null ? null : self::current()->where('user_id', $user->id)->where('supplier_id', $supplierId)->first();
    }

    public function isVisibleTo(User $user): bool
    {
        return $this->user_id === $user->id || $user->hasPermission('interests.manage');
    }

    public function isCurrent(): bool
    {
        return $this->ended_on === null || $this->ended_on->gte(today());
    }

    public function isReviewed(): bool
    {
        return $this->reviewed_at !== null;
    }

    /**
     * Someone else's declaration not yet reviewed, for a manager.
     */
    public function canBeReviewedBy(User $user): bool
    {
        return ! $this->isReviewed() && $user->hasPermission('interests.manage') && $this->user_id !== $user->id;
    }

    public function canBeEndedBy(User $user): bool
    {
        return $this->ended_on === null && ($this->user_id === $user->id || $user->hasPermission('interests.manage'));
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }
}
