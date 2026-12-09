<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One task on a new starter's checklist.
 */
#[Fillable(['onboarding_checklist_id', 'title', 'position', 'done_by_id', 'done_at'])]
class OnboardingItem extends Model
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
        return ['onboarding_checklist_id' => 'integer', 'position' => 'integer', 'done_by_id' => 'integer', 'done_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<OnboardingChecklist, $this>
     */
    public function checklist(): BelongsTo
    {
        return $this->belongsTo(OnboardingChecklist::class, 'onboarding_checklist_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function doneBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'done_by_id');
    }
}
