<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * An idea in the suggestion box. Anyone votes once; a manager moves it
 * through review and answers. Anonymous ideas have no author stored.
 */
#[Fillable(['user_id', 'title', 'body', 'status', 'response', 'responded_by_id', 'responded_at'])]
class Suggestion extends Model
{
    /**
     * @var array<string, string>
     */
    public const STATUSES = ['new' => 'New', 'reviewing' => 'Being looked at', 'planned' => 'Planned', 'done' => 'Done', 'declined' => 'Not going ahead'];

    /**
     * @var array<string, list<string>>
     */
    public const TABS = ['open' => ['new', 'reviewing', 'planned'], 'closed' => ['done', 'declined']];

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['user_id' => 'integer', 'responded_by_id' => 'integer', 'responded_at' => 'datetime'];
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
    public function respondedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responded_by_id');
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function voters(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'suggestion_votes')->withTimestamps();
    }

    /**
     * @param  Builder<Suggestion>  $query
     */
    public function scopeInTab(Builder $query, string $tab): void
    {
        $query->whereIn('status', self::TABS[$tab] ?? self::TABS['open']);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
