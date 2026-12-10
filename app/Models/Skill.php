<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Something a team needs people to be able to do.
 */
#[Fillable(['name', 'category', 'description'])]
class Skill extends Model
{
    /** How well someone can do a skill. */
    public const LEVELS = [1 => 'Learning', 2 => 'Can do with help', 3 => 'Can do on their own', 4 => 'Can teach others'];

    /** The level from which someone counts as cover. */
    public const COVER_LEVEL = 3;

    /** Fewer people than this able to do a skill on their own is a risk. */
    public const MIN_COVER = 2;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return HasMany<UserSkill, $this>
     */
    public function ratings(): HasMany
    {
        return $this->hasMany(UserSkill::class);
    }

    /**
     * Whether $user may rate $person: skills editors rate anyone, managers their own team.
     */
    public static function mayBeRatedBy(User $person, User $user): bool
    {
        return $user->can('skills.edit') || ($person->manager_id === $user->id && $person->id !== $user->id);
    }
}
