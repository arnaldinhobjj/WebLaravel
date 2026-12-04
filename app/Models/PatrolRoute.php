<?php

namespace App\Models;

use Database\Factories\PatrolRouteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A patrol route: checkpoints to visit in order, and how often it should be walked.
 */
#[Fillable(['name', 'description', 'building_id', 'every_hours'])]
class PatrolRoute extends Model
{
    /** @use HasFactory<PatrolRouteFactory> */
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
        return ['building_id' => 'integer', 'every_hours' => 'integer'];
    }

    /**
     * @return BelongsTo<Building, $this>
     */
    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    /**
     * @return HasMany<PatrolCheckpoint, $this>
     */
    public function checkpoints(): HasMany
    {
        return $this->hasMany(PatrolCheckpoint::class)->orderBy('position')->orderBy('id');
    }

    /**
     * @return HasMany<Patrol, $this>
     */
    public function patrols(): HasMany
    {
        return $this->hasMany(Patrol::class);
    }

    /**
     * The most recently finished patrol.
     *
     * @return HasOne<Patrol, $this>
     */
    public function lastPatrol(): HasOne
    {
        return $this->hasOne(Patrol::class)->ofMany(['finished_at' => 'max', 'id' => 'max'], fn ($query) => $query->whereNotNull('finished_at'));
    }

    /**
     * Whether the route should have been walked again by now.
     */
    public function isOverdue(): bool
    {
        if ($this->every_hours === null) {
            return false;
        }

        $last = $this->lastPatrol?->finished_at;

        return $last === null || $last->lt(now()->subHours($this->every_hours));
    }

    /**
     * Updates the checkpoints from one name per line: names that stay keep their
     * history, new ones are added and missing ones removed.
     *
     * @param  list<string>  $names
     */
    public function syncCheckpoints(array $names): void
    {
        $existing = $this->checkpoints()->get()->keyBy(fn (PatrolCheckpoint $checkpoint): string => mb_strtolower($checkpoint->name));
        $kept = [];

        foreach (array_values($names) as $position => $name) {
            $checkpoint = $existing->get(mb_strtolower($name));
            if ($checkpoint !== null && ! in_array($checkpoint->id, $kept, true)) {
                $checkpoint->update(['name' => $name, 'position' => $position]);
            } else {
                $checkpoint = $this->checkpoints()->create(['name' => $name, 'position' => $position]);
            }
            $kept[] = $checkpoint->id;
        }

        $this->checkpoints()->whereKeyNot($kept)->delete();
    }
}
