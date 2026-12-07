<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * A company policy people must read and confirm. Changing its text makes a
 * new version, which everyone it is for has to confirm again.
 */
#[Fillable(['title', 'summary', 'tag_id', 'owner_id', 'version', 'body'])]
class PolicyDocument extends Model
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
        return ['tag_id' => 'integer', 'owner_id' => 'integer', 'version' => 'integer'];
    }

    /**
     * @return BelongsTo<Tag, $this>
     */
    public function tag(): BelongsTo
    {
        return $this->belongsTo(Tag::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * @return HasMany<PolicyVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(PolicyVersion::class)->orderByDesc('version');
    }

    /**
     * @return HasMany<PolicyAcknowledgement, $this>
     */
    public function acknowledgements(): HasMany
    {
        return $this->hasMany(PolicyAcknowledgement::class);
    }

    /**
     * Policies meant for the person: for everyone, or for one of their tags.
     *
     * @param  Builder<PolicyDocument>  $query
     */
    public function scopeFor(Builder $query, User $person): void
    {
        $query->where(fn (Builder $audience) => $audience->whereNull('tag_id')->orWhereIn('tag_id', $person->allTags()->pluck('id')->all()));
    }

    /**
     * Policies for the person whose current version they haven't confirmed.
     *
     * @param  Builder<PolicyDocument>  $query
     */
    public function scopeToConfirmBy(Builder $query, User $person): void
    {
        $query->for($person)->whereDoesntHave('acknowledgements', fn (Builder $acknowledged) => $acknowledged
            ->where('user_id', $person->id)->whereColumn('policy_acknowledgements.version', 'policy_documents.version'));
    }

    public function isFor(User $person): bool
    {
        return $this->tag_id === null || $person->allTags()->contains('id', $this->tag_id);
    }

    /**
     * Everyone it is for: every person, or those with its tag directly or through their department.
     *
     * @return Collection<int, User>
     */
    public function audience(): Collection
    {
        if ($this->tag_id === null) {
            return User::orderBy('name')->get(['id', 'name']);
        }

        return User::where(fn (Builder $query) => $query->whereHas('tags', fn (Builder $tags) => $tags->whereKey($this->tag_id))
            ->orWhereHas('department.tags', fn (Builder $tags) => $tags->whereKey($this->tag_id)))
            ->orderBy('name')->get(['id', 'name']);
    }

    /**
     * When the person confirmed the current version, if they have.
     */
    public function confirmationBy(User $person): ?PolicyAcknowledgement
    {
        return $this->acknowledgements()->where('user_id', $person->id)->where('version', $this->version)->first();
    }

    /**
     * Their latest confirmation of any version, to say "you confirmed version 2".
     */
    public function latestConfirmationBy(User $person): ?PolicyAcknowledgement
    {
        return $this->acknowledgements()->where('user_id', $person->id)->orderByDesc('version')->first();
    }

    public function audienceLabel(): string
    {
        return $this->tag === null ? 'Everyone' : "People tagged {$this->tag->name}";
    }

    /**
     * Publish the text as a new version (the first one when it is new).
     */
    public function publish(string $body, ?string $changes, User $by): void
    {
        $version = $this->exists ? $this->version + 1 : 1;
        $this->fill(['body' => $body, 'version' => $version])->save();
        $this->versions()->create(['version' => $version, 'body' => $body, 'changes' => $changes, 'published_by_id' => $by->id, 'published_at' => now()]);
    }
}
