<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something a fire risk assessment found that needs doing, by a date set
 * by its priority.
 */
#[Fillable(['fire_risk_assessment_id', 'description', 'priority', 'due_on', 'done_on', 'done_by_id', 'note'])]
class FireRiskAction extends Model
{
    /**
     * The priority and how long it normally gets.
     *
     * @var array<string, array{label: string, days: int}>
     */
    public const PRIORITIES = [
        'high' => ['label' => 'High', 'days' => 7],
        'medium' => ['label' => 'Medium', 'days' => 30],
        'low' => ['label' => 'Low', 'days' => 90],
    ];

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['fire_risk_assessment_id' => 'integer', 'due_on' => 'date', 'done_on' => 'date', 'done_by_id' => 'integer'];
    }

    /**
     * @return BelongsTo<FireRiskAssessment, $this>
     */
    public function assessment(): BelongsTo
    {
        return $this->belongsTo(FireRiskAssessment::class, 'fire_risk_assessment_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function doneBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'done_by_id');
    }

    public function isOverdue(): bool
    {
        return $this->done_on === null && $this->due_on->lt(today());
    }
}
