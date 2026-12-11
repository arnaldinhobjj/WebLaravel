<?php

namespace App\Models;

use App\Support\Like;
use Database\Factories\VisitorFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Someone visiting the site: expected (pre-registered), on site (signed in)
 * or gone (signed out).
 */
#[Fillable(['name', 'company', 'host_id', 'purpose', 'badge', 'expected_at', 'arrived_at', 'left_at', 'registered_by_id'])]
class Visitor extends Model
{
    /** @use HasFactory<VisitorFactory> */
    use HasFactory;

    /** The tabs of the visitor log. */
    public const VIEWS = ['today' => 'Today', 'on_site' => 'On site', 'expected' => 'Expected', 'all' => 'All visits'];

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'host_id' => 'integer',
            'registered_by_id' => 'integer',
            'expected_at' => 'datetime',
            'arrived_at' => 'datetime',
            'left_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function host(): BelongsTo
    {
        return $this->belongsTo(User::class, 'host_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function registeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registered_by_id');
    }

    public function isOnSite(): bool
    {
        return $this->arrived_at !== null && $this->left_at === null;
    }

    public function hasLeft(): bool
    {
        return $this->left_at !== null;
    }

    public function isExpected(): bool
    {
        return $this->arrived_at === null;
    }

    /**
     * Still signed in from an earlier day: probably forgot to sign out.
     */
    public function isOverstaying(): bool
    {
        return $this->isOnSite() && $this->arrived_at->lt(today());
    }

    /**
     * A pre-registered visitor whose expected time is over an hour ago.
     */
    public function isLate(): bool
    {
        return $this->isExpected() && $this->expected_at !== null && $this->expected_at->lt(now()->subHour());
    }

    /**
     * @param  Builder<Visitor>  $query
     */
    public function scopeOnSite(Builder $query): void
    {
        $query->whereNotNull('arrived_at')->whereNull('left_at');
    }

    /**
     * Visits for one tab of the log.
     *
     * @param  Builder<Visitor>  $query
     */
    public function scopeForView(Builder $query, string $view): void
    {
        match ($view) {
            'on_site' => $query->onSite(),
            'expected' => $query->whereNull('arrived_at'),
            'today' => $query->where(fn (Builder $today) => $today
                ->where(fn (Builder $onSite) => $onSite->onSite())
                ->orWhereBetween('arrived_at', [today(), today()->endOfDay()])
                ->orWhere(fn (Builder $expected) => $expected->whereNull('arrived_at')->whereBetween('expected_at', [today(), today()->endOfDay()]))),
            default => null,
        };
    }

    /**
     * Matches the name, company, badge or purpose.
     *
     * @param  Builder<Visitor>  $query
     */
    public function scopeSearch(Builder $query, string $term): void
    {
        $like = Like::contains(mb_strtolower($term));
        $query->where(fn (Builder $match) => $match
            ->whereRaw('lower(name) like ? escape \'!\'', [$like])
            ->orWhereRaw('lower(company) like ? escape \'!\'', [$like])
            ->orWhereRaw('lower(badge) like ? escape \'!\'', [$like])
            ->orWhereRaw('lower(purpose) like ? escape \'!\'', [$like]));
    }

    /**
     * Placeholder values for the host's email (`${{ visitor.name }}` and so on).
     *
     * @return array<string, string>
     */
    public function emailValues(): array
    {
        return [
            'name' => $this->name,
            'company' => $this->company ?? '—',
            'purpose' => $this->purpose ?? '—',
            'badge' => $this->badge ?? '—',
            'url' => route('visitors.index'),
        ];
    }
}
