<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A probation review: the midpoint check-in or the end review.
 */
#[Fillable(['probation_id', 'stage', 'held_on', 'outcome', 'extended_to', 'notes', 'reviewer_id'])]
class ProbationReview extends Model
{
    /** @var array<string, string> */
    public const STAGES = ['midpoint' => 'Midpoint review', 'final' => 'End review'];

    /** @var array<string, array<string, string>> */
    public const OUTCOMES = [
        'midpoint' => ['on_track' => 'On track', 'concerns' => 'Concerns raised'],
        'final' => ['passed' => 'Passed', 'extended' => 'Extended', 'failed' => 'Not passed'],
    ];

    /** Longest an end review can extend a probation by, in months. */
    public const MAX_EXTENSION_MONTHS = 6;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['probation_id' => 'integer', 'held_on' => 'date', 'extended_to' => 'date', 'reviewer_id' => 'integer'];
    }

    /**
     * @return BelongsTo<Probation, $this>
     */
    public function probation(): BelongsTo
    {
        return $this->belongsTo(Probation::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    public function outcomeLabel(): string
    {
        return self::OUTCOMES[$this->stage][$this->outcome] ?? $this->outcome;
    }
}
