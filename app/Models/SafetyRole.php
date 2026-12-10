<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A safety role such as first aider or fire marshal. With a training
 * course, only holders whose certificate is in date count as cover.
 */
#[Fillable(['name', 'training_course_id'])]
class SafetyRole extends Model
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
        return ['training_course_id' => 'integer'];
    }

    /**
     * @return BelongsTo<TrainingCourse, $this>
     */
    public function course(): BelongsTo
    {
        return $this->belongsTo(TrainingCourse::class, 'training_course_id');
    }

    /**
     * @return HasMany<SafetyRoleHolder, $this>
     */
    public function holders(): HasMany
    {
        return $this->hasMany(SafetyRoleHolder::class);
    }

    /**
     * @return HasMany<SafetyRoleTarget, $this>
     */
    public function targets(): HasMany
    {
        return $this->hasMany(SafetyRoleTarget::class);
    }
}
