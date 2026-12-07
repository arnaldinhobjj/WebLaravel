<?php

namespace App\Models;

use Database\Factories\RiskFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A risk on the register, scored likelihood × impact (each 1–5), with an
 * owner, what is done about it and when to look at it again.
 */
#[Fillable(['title', 'description', 'category', 'likelihood', 'impact', 'owner_id', 'mitigation', 'status', 'review_on', 'closed_at'])]
class Risk extends Model
{
    /** @use HasFactory<RiskFactory> */
    use HasFactory;

    /** @var array<string, string> */
    public const CATEGORIES = ['safety' => 'Health and safety', 'security' => 'Security', 'operational' => 'Operational', 'financial' => 'Financial', 'compliance' => 'Compliance', 'environmental' => 'Environmental'];

    /** @var array<int, string> */
    public const LIKELIHOODS = [1 => 'Rare', 2 => 'Unlikely', 3 => 'Possible', 4 => 'Likely', 5 => 'Almost certain'];

    /** @var array<int, string> */
    public const IMPACTS = [1 => 'Negligible', 2 => 'Minor', 3 => 'Moderate', 4 => 'Major', 5 => 'Severe'];

    /** @var array<string, string> */
    public const TABS = ['open' => 'Open', 'review' => 'Review due', 'mine' => 'Mine', 'closed' => 'Closed'];

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['likelihood' => 'integer', 'impact' => 'integer', 'owner_id' => 'integer', 'review_on' => 'date', 'closed_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * @return HasMany<RiskReview, $this>
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(RiskReview::class)->latest('id');
    }

    /**
     * @param  Builder<Risk>  $query
     */
    public function scopeInTab(Builder $query, string $tab, User $me): void
    {
        match ($tab) {
            'review' => $query->where('status', 'open')->whereNotNull('review_on')->where('review_on', '<=', today()->toDateString()),
            'mine' => $query->where('status', 'open')->where('owner_id', $me->id),
            'closed' => $query->where('status', 'closed'),
            default => $query->where('status', 'open'),
        };
    }

    public function score(): int
    {
        return $this->likelihood * $this->impact;
    }

    /**
     * Low (1–4), Medium (5–9), High (10–15) or Critical (16–25) for a score.
     */
    public static function levelFor(int $score): string
    {
        return match (true) {
            $score >= 16 => 'critical',
            $score >= 10 => 'high',
            $score >= 5 => 'medium',
            default => 'low',
        };
    }

    public function level(): string
    {
        return self::levelFor($this->score());
    }

    public function isReviewDue(): bool
    {
        return $this->status === 'open' && $this->review_on !== null && $this->review_on->lte(today());
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? ucfirst($this->category);
    }

    /**
     * Records a review: the new scores, a note and when to look again.
     */
    public function review(User $reviewer, int $likelihood, int $impact, ?string $note, ?string $nextReviewOn): RiskReview
    {
        $review = $this->reviews()->create(['user_id' => $reviewer->id, 'likelihood' => $likelihood, 'impact' => $impact, 'note' => $note]);
        $this->update(['likelihood' => $likelihood, 'impact' => $impact, 'review_on' => $nextReviewOn]);

        return $review;
    }

    /**
     * @return HasMany<CorrectiveAction, $this>
     */
    public function correctiveActions(): HasMany
    {
        return $this->hasMany(CorrectiveAction::class)->orderByRaw('done_at is not null')->orderBy('due_on');
    }
}
