<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A how-to article in the knowledge base. Drafts are only seen by the
 * people who write articles.
 */
#[Fillable(['title', 'category', 'summary', 'body', 'is_published', 'author_id', 'updated_by_id', 'published_at'])]
class KbArticle extends Model
{
    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_published' => 'boolean', 'author_id' => 'integer', 'published_at' => 'datetime', 'view_count' => 'integer'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_id');
    }

    /**
     * @return HasMany<KbArticleVote, $this>
     */
    public function votes(): HasMany
    {
        return $this->hasMany(KbArticleVote::class);
    }

    /**
     * @param  Builder<KbArticle>  $query
     */
    public function scopePublished(Builder $query): void
    {
        $query->where('is_published', true);
    }

    /**
     * Articles whose title, summary or text contain every word searched for.
     *
     * @param  Builder<KbArticle>  $query
     */
    public function scopeMatching(Builder $query, string $search): void
    {
        foreach (array_slice(preg_split('/\s+/', mb_strtolower(trim($search)), -1, PREG_SPLIT_NO_EMPTY), 0, 6) as $word) {
            $like = '%'.addcslashes($word, '%_\\').'%';
            $query->where(fn (Builder $words) => $words->whereRaw('lower(title) like ?', [$like])
                ->orWhereRaw('lower(summary) like ?', [$like])->orWhereRaw('lower(body) like ?', [$like]));
        }
    }

    /**
     * @param  Builder<KbArticle>  $query
     */
    public function scopeWithVotes(Builder $query): void
    {
        $query->withCount(['votes as helpful_count' => fn (Builder $votes) => $votes->where('helpful', true), 'votes as unhelpful_count' => fn (Builder $votes) => $votes->where('helpful', false)]);
    }

    /**
     * Writers change their own articles; editors change any.
     */
    public function isEditableBy(User $user): bool
    {
        return $user->can('knowledge_base.edit') || ($this->author_id === $user->id && $user->can('knowledge_base.create'));
    }

    /**
     * @return list<string>
     */
    public static function categories(): array
    {
        return static::query()->distinct()->orderBy('category')->pluck('category')->all();
    }
}
