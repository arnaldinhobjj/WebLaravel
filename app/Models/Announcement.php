<?php

namespace App\Models;

use Database\Factories\AnnouncementFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * A notice to everyone, or to the people with one tag. People mark it read,
 * and whoever posted it sees who hasn't yet. It stops showing after it expires.
 */
#[Fillable(['title', 'body', 'tag_id', 'author_id', 'expires_on'])]
class Announcement extends Model
{
    /** @use HasFactory<AnnouncementFactory> */
    use HasFactory;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['tag_id' => 'integer', 'author_id' => 'integer', 'expires_on' => 'date'];
    }

    /**
     * Who it is for; none means everyone.
     *
     * @return BelongsTo<Tag, $this>
     */
    public function tag(): BelongsTo
    {
        return $this->belongsTo(Tag::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /**
     * @return HasMany<AnnouncementRead, $this>
     */
    public function reads(): HasMany
    {
        return $this->hasMany(AnnouncementRead::class);
    }

    /**
     * Announcements meant for the person: for everyone, or for one of their tags.
     *
     * @param  Builder<Announcement>  $query
     */
    public function scopeFor(Builder $query, User $person): void
    {
        $query->where(fn (Builder $audience) => $audience->whereNull('tag_id')->orWhereIn('tag_id', $person->allTags()->pluck('id')->all()));
    }

    /**
     * Not past their expiry date.
     *
     * @param  Builder<Announcement>  $query
     */
    public function scopeCurrent(Builder $query): void
    {
        $query->where(fn (Builder $live) => $live->whereNull('expires_on')->orWhere('expires_on', '>=', today()->toDateString()));
    }

    /**
     * Current announcements for the person that they haven't read.
     *
     * @param  Builder<Announcement>  $query
     */
    public function scopeUnreadBy(Builder $query, User $person): void
    {
        $query->for($person)->current()->whereDoesntHave('reads', fn (Builder $reads) => $reads->where('user_id', $person->id));
    }

    /**
     * Everyone it is for: every person, or those with its tag directly or through their department.
     *
     * @return Collection<int, User>
     */
    public function audience(): Collection
    {
        if ($this->tag === null) {
            return User::orderBy('name')->get(['id', 'name']);
        }

        return User::where(fn (Builder $query) => $query->whereHas('tags', fn (Builder $tags) => $tags->whereKey($this->tag_id))
            ->orWhereHas('department.tags', fn (Builder $tags) => $tags->whereKey($this->tag_id)))
            ->orderBy('name')->get(['id', 'name']);
    }

    public function isReadBy(User $person): bool
    {
        return $this->reads()->where('user_id', $person->id)->exists();
    }

    public function markReadBy(User $person): void
    {
        $this->reads()->firstOrCreate(['user_id' => $person->id], ['read_at' => now()]);
    }

    public function audienceLabel(): string
    {
        return $this->tag === null ? 'Everyone' : "People tagged {$this->tag->name}";
    }

    public function hasExpired(): bool
    {
        return $this->expires_on !== null && $this->expires_on->lt(today());
    }
}
