<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A new starter's probation: a midpoint review, then an end review that
 * passes it, extends it or ends it.
 */
#[Fillable(['user_id', 'starts_on', 'midpoint_on', 'ends_on', 'outcome', 'closed_on', 'created_by_id'])]
class Probation extends Model
{
    /** Default length of a probation, in months. */
    public const MONTHS = 6;

    /** Longest probation HR can set, in months. */
    public const MAX_MONTHS = 12;

    /** Days before the end that the end review shows as due. */
    public const FINAL_DUE_DAYS = 14;

    /** @var array<string, string> */
    public const OUTCOMES = ['passed' => 'Passed', 'failed' => 'Not passed'];

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['user_id' => 'integer', 'starts_on' => 'date', 'midpoint_on' => 'date', 'ends_on' => 'date', 'closed_on' => 'date', 'created_by_id' => 'integer'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<ProbationReview, $this>
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(ProbationReview::class)->orderByDesc('held_on')->orderByDesc('id');
    }

    /**
     * HR see every probation; anyone else sees their own and those of the
     * people who report to them.
     */
    public function isVisibleTo(User $viewer): bool
    {
        return $viewer->can('probation.view_all') || $this->user_id === $viewer->id || $this->user?->manager_id === $viewer->id;
    }

    /**
     * HR or the person's manager can record a review, never the person.
     */
    public function mayBeReviewedBy(User $reviewer): bool
    {
        return $this->user_id !== $reviewer->id && $reviewer->can('probation.edit')
            && ($reviewer->can('probation.view_all') || $this->user?->manager_id === $reviewer->id);
    }

    public function hasMidpointReview(): bool
    {
        return $this->reviews->contains('stage', 'midpoint');
    }

    /**
     * passed or failed once closed; otherwise overdue (past its end),
     * final_due (ends within FINAL_DUE_DAYS), midpoint_due or on_track.
     */
    public function status(): string
    {
        return match (true) {
            $this->outcome !== null => $this->outcome,
            $this->ends_on->lt(today()) => 'overdue',
            $this->ends_on->lte(today()->addDays(self::FINAL_DUE_DAYS)) => 'final_due',
            $this->midpoint_on->lte(today()) && ! $this->hasMidpointReview() => 'midpoint_due',
            default => 'on_track',
        };
    }
}
