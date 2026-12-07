<?php

namespace App\Models;

use Database\Factories\SiteKeyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

/**
 * A physical key, or a set of identical copies, and what it opens. Copies are
 * issued to people and handed back.
 */
#[Fillable(['code', 'opens', 'building_id', 'copies', 'restricted', 'kept_in', 'notes'])]
class SiteKey extends Model
{
    /** @use HasFactory<SiteKeyFactory> */
    use HasFactory;

    /** @var array<string, string> */
    public const TABS = ['all' => 'All keys', 'out' => 'Out', 'overdue' => 'Overdue', 'mine' => 'With me'];

    /** Copies allowed for one key. */
    public const MAX_COPIES = 50;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['building_id' => 'integer', 'copies' => 'integer', 'restricted' => 'boolean'];
    }

    /**
     * @return BelongsTo<Building, $this>
     */
    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    /**
     * Every time a copy went out, newest first.
     *
     * @return HasMany<KeyIssue, $this>
     */
    public function issues(): HasMany
    {
        return $this->hasMany(KeyIssue::class)->latest('id');
    }

    /**
     * Copies out right now.
     *
     * @return HasMany<KeyIssue, $this>
     */
    public function out(): HasMany
    {
        return $this->hasMany(KeyIssue::class)->whereNull('returned_at')->orderBy('id');
    }

    /**
     * @param  Builder<SiteKey>  $query
     */
    public function scopeInTab(Builder $query, string $tab, User $me): void
    {
        match ($tab) {
            'out' => $query->whereHas('out'),
            'overdue' => $query->whereHas('out', fn (Builder $issue) => $issue->overdue()),
            'mine' => $query->whereHas('out', fn (Builder $issue) => $issue->where('user_id', $me->id)),
            default => null,
        };
    }

    /**
     * Copies still in the cabinet.
     */
    public function available(): int
    {
        $out = $this->relationLoaded('out') ? $this->out->count() : $this->out()->count();

        return max(0, $this->copies - $out);
    }

    /**
     * Gives a copy to someone. Refused when every copy is out.
     */
    public function issueTo(User $holder, User $by, ?string $dueBackOn, ?string $purpose): KeyIssue
    {
        if ($this->available() === 0) {
            throw ValidationException::withMessages(['user_id' => $this->copies === 1
                ? "{$this->code} is out with {$this->out()->first()?->holder?->name}. Take it back first."
                : "All {$this->copies} copies of {$this->code} are out."]);
        }

        return $this->issues()->create(['user_id' => $holder->id, 'issued_by_id' => $by->id, 'due_back_on' => $dueBackOn, 'purpose' => $purpose]);
    }

    public function label(): string
    {
        return "{$this->code} {$this->opens}";
    }
}
