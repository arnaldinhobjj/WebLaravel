<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A review of who has access to a system: the reviewer keeps, removes or
 * changes each account, IT makes the removals and changes, and the review
 * is closed. A repeating review schedules the next one when it closes.
 */
#[Fillable(['system', 'reviewer_id', 'due_on', 'repeat_every_months', 'status', 'completed_on', 'summary', 'created_by_id'])]
class AccessReview extends Model
{
    public const STATUSES = ['open' => 'Open', 'done' => 'Done'];

    public const REPEATS = [3 => 'Every 3 months', 6 => 'Every 6 months', 12 => 'Every year'];

    public const MAX_ACCOUNTS = 500;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['reviewer_id' => 'integer', 'created_by_id' => 'integer', 'repeat_every_months' => 'integer', 'due_on' => 'date', 'completed_on' => 'date'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    /**
     * @return HasMany<AccessReviewEntry, $this>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(AccessReviewEntry::class)->orderBy('account')->orderBy('id');
    }

    /**
     * Every review for those who can see them, otherwise the ones they review.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (! $user->hasPermission('access_reviews.view')) {
            $query->where('reviewer_id', $user->id);
        }
    }

    public function isVisibleTo(User $user): bool
    {
        return $user->hasPermission('access_reviews.view') || $this->reviewer_id === $user->id;
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    public function isOverdue(): bool
    {
        return $this->isOpen() && $this->due_on->lt(today());
    }

    public function mayBeDecidedBy(User $user): bool
    {
        return $this->isOpen() && ($user->hasPermission('access_reviews.edit') || $this->reviewer_id === $user->id);
    }

    /**
     * What still stands between it and closing, in words. Uses the loaded
     * entries.
     *
     * @return list<string>
     */
    public function stillToDo(): array
    {
        $undecided = $this->entries->whereNull('decision')->count();
        $toAction = $this->entries->filter(fn (AccessReviewEntry $entry): bool => $entry->needsAction())->count();

        return array_values(array_filter([
            $undecided > 0 ? 'Decide on '.$undecided.' '.str('account')->plural($undecided).'.' : null,
            $toAction > 0 ? 'Remove or change access for '.$toAction.' '.str('account')->plural($toAction).'.' : null,
        ]));
    }
}
