<?php

namespace App\Models;

use Database\Factories\TeamFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A team across departments, such as the first aiders: its lead, members
 * and the training every member needs.
 */
#[Fillable(['name', 'description', 'lead_id'])]
class Team extends Model
{
    /** @use HasFactory<TeamFactory> */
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
        return ['lead_id' => 'integer'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lead_id');
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->orderBy('name');
    }

    /**
     * Courses every member of the team must have, and keep, valid.
     *
     * @return BelongsToMany<TrainingCourse, $this>
     */
    public function requiredCourses(): BelongsToMany
    {
        return $this->belongsToMany(TrainingCourse::class)->orderBy('name');
    }

    /**
     * Whether this person may change the team's members: people who edit teams, or its lead.
     */
    public function canBeManagedBy(User $person): bool
    {
        return $person->hasPermission('teams.edit') || ($this->lead_id !== null && $this->lead_id === $person->id);
    }
}
