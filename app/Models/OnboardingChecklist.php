<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A new starter's checklist: the standard tasks as they were on the day it
 * was made, each ticked off with who did it.
 */
#[Fillable(['user_id', 'starts_on', 'created_by_id'])]
class OnboardingChecklist extends Model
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
        return ['user_id' => 'integer', 'created_by_id' => 'integer', 'starts_on' => 'date'];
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
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    /**
     * @return HasMany<OnboardingItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(OnboardingItem::class)->orderBy('position')->orderBy('id');
    }
}
