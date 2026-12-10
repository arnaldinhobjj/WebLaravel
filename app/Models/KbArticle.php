<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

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

    /** Words too common to say what a ticket is about. */
    private const SUGGESTION_STOP_WORDS = ['about', 'after', 'again', 'cannot', 'could', 'does', 'doesn', 'from', 'have', 'help', 'into', 'just', 'need', 'please', 'should', 'some', 'that', 'their', 'there', 'they', 'this', 'when', 'where', 'which', 'while', 'with', 'won', 'working', 'would', 'your'];

    /**
     * Published articles that may answer a ticket about $text: those sharing
     * the most of its words, counting a word in the title most, then the
     * summary, then the text; the most read first when they tie. The score
     * is worked out in the query, so the best match isn't lost behind
     * popular articles that only share a common word.
     *
     * @return Collection<int, KbArticle>
     */
    public static function suggestionsFor(string $text, int $limit = 5): Collection
    {
        $words = collect(preg_split('/[^\pL\pN]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY))
            ->filter(fn (string $word): bool => mb_strlen($word) >= 4 && ! in_array($word, self::SUGGESTION_STOP_WORDS, true))
            ->map(fn (string $word): string => self::stem($word))
            ->unique()->take(8)->values();
        if ($words->isEmpty()) {
            return collect();
        }

        $score = [];
        $bindings = [];
        foreach ($words as $word) {
            $like = '%'.addcslashes($word, '%_\\').'%';
            $score[] = '(case when lower(title) like ? then 3 when lower(summary) like ? then 2 when lower(body) like ? then 1 else 0 end)';
            array_push($bindings, $like, $like, $like);
        }
        $score = implode(' + ', $score);

        return self::published()
            ->select((new self)->getTable().'.*')->selectRaw("{$score} as suggestion_score", $bindings)
            ->whereRaw("{$score} > 0", $bindings)
            ->orderByRaw("{$score} desc", $bindings)->orderByDesc('view_count')->orderBy('title')
            ->limit($limit)->get();
    }

    /**
     * A word without its ending, so "jamming", "jammed" and "jams" all find
     * "jam": -ing, -ed, -es or -s comes off, then a doubled last consonant.
     */
    private static function stem(string $word): string
    {
        foreach (['ing', 'ed', 'es', 's'] as $ending) {
            if (str_ends_with($word, $ending) && mb_strlen($word) - strlen($ending) >= 3) {
                $word = mb_substr($word, 0, -strlen($ending));
                break;
            }
        }

        return preg_match('/([b-df-hj-np-tv-z])\1$/', $word) && mb_strlen($word) > 3 ? mb_substr($word, 0, -1) : $word;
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
