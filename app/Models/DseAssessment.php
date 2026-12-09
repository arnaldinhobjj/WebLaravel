<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A display screen equipment (workstation) self-assessment.
 */
#[Fillable(['user_id', 'completed_on', 'issues', 'issue_count', 'comments', 'reviewed_at', 'reviewed_by_id', 'review_note'])]
class DseAssessment extends Model
{
    /**
     * The checklist: each is answered yes (fine) or no (an issue).
     *
     * @var array<string, string>
     */
    public const QUESTIONS = [
        'screen' => 'The top of my screen is at or just below eye level, about an arm’s length away',
        'glare' => 'There is no glare or reflection on my screen',
        'chair' => 'My chair adjusts and supports my lower back',
        'feet' => 'My feet rest flat on the floor or on a footrest',
        'keyboard' => 'My keyboard and mouse are close and my wrists are straight',
        'space' => 'I have enough room on my desk and under it',
        'breaks' => 'I take regular breaks from the screen',
        'comfort' => 'I have no aches, pains or eye strain from working at my screen',
    ];

    /** Assessments are repeated this often, or sooner when a workstation changes. */
    public const EVERY_MONTHS = 12;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['user_id' => 'integer', 'reviewed_by_id' => 'integer', 'issue_count' => 'integer', 'completed_on' => 'date', 'issues' => 'array', 'reviewed_at' => 'datetime'];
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
     * Flagged issues nobody has reviewed yet.
     *
     * @param  Builder<DseAssessment>  $query
     */
    public function scopeAwaitingReview(Builder $query): void
    {
        $query->whereNull('reviewed_at')->where('issue_count', '>', 0);
    }

    public function needsReview(): bool
    {
        return $this->reviewed_at === null && $this->issues !== [];
    }

    public function nextDueOn(): CarbonInterface
    {
        return $this->completed_on->copy()->addMonthsNoOverflow(self::EVERY_MONTHS);
    }

    /**
     * @return list<string>
     */
    public function issueLabels(): array
    {
        return array_values(array_map(fn (string $key): string => self::QUESTIONS[$key] ?? $key, $this->issues));
    }
}
