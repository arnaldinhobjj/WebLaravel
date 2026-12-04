<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One walk of a patrol route by a person, with the checkpoints they ticked.
 * Finishing it counts the checkpoints missed and the problems found.
 */
#[Fillable(['user_id', 'started_at', 'finished_at', 'missed_count', 'problem_count'])]
class Patrol extends Model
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
        return [
            'patrol_route_id' => 'integer',
            'user_id' => 'integer',
            'missed_count' => 'integer',
            'problem_count' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<PatrolRoute, $this>
     */
    public function route(): BelongsTo
    {
        return $this->belongsTo(PatrolRoute::class, 'patrol_route_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<PatrolCheck, $this>
     */
    public function checks(): HasMany
    {
        return $this->hasMany(PatrolCheck::class)->orderBy('checked_at')->orderBy('id');
    }

    /**
     * The person walking it, or anyone who plans patrols, may tick checkpoints and finish it.
     */
    public function canBeWalkedBy(User $person): bool
    {
        return $this->finished_at === null && ($this->user_id === $person->id || $person->hasPermission('patrols.edit'));
    }

    /**
     * Ends the patrol, counting the route's checkpoints that were not checked.
     */
    public function finish(): void
    {
        $checked = $this->checks()->pluck('patrol_checkpoint_id')->filter()->all();

        $this->update([
            'finished_at' => now(),
            'missed_count' => $this->route->checkpoints()->whereKeyNot($checked)->count(),
            'problem_count' => $this->checks()->where('problem', true)->count(),
        ]);
    }
}
