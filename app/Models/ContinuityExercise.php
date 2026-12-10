<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An exercise that tested a continuity plan: talked through at a desk,
 * walked through on site, or run for real.
 */
#[Fillable(['continuity_plan_id', 'tested_on', 'kind', 'result', 'recovered_in_hours', 'notes', 'lessons', 'tested_by_id'])]
class ContinuityExercise extends Model
{
    public const KINDS = ['desk' => 'Desk exercise', 'walkthrough' => 'Walk-through', 'live' => 'Live test'];

    public const RESULTS = ['passed' => 'Worked', 'issues' => 'Worked, with issues', 'failed' => 'Didn’t work'];

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['continuity_plan_id' => 'integer', 'tested_by_id' => 'integer', 'recovered_in_hours' => 'integer', 'tested_on' => 'date'];
    }

    /**
     * @return BelongsTo<ContinuityPlan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(ContinuityPlan::class, 'continuity_plan_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function testedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tested_by_id');
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }

    public function resultLabel(): string
    {
        return self::RESULTS[$this->result] ?? $this->result;
    }

    /**
     * Whether recovery took longer than the plan allows.
     */
    public function missedTarget(): bool
    {
        return $this->recovered_in_hours !== null && $this->recovered_in_hours > $this->plan->recovery_hours;
    }
}
