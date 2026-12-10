<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One check of whether we comply with a legal requirement, and what's
 * being done when we don't fully.
 */
#[Fillable(['legal_requirement_id', 'evaluated_on', 'result', 'note', 'evaluated_by_id'])]
class LegalEvaluation extends Model
{
    public const RESULTS = ['compliant' => 'Compliant', 'partly' => 'Partly compliant', 'not' => 'Not compliant'];

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['legal_requirement_id' => 'integer', 'evaluated_by_id' => 'integer', 'evaluated_on' => 'date'];
    }

    /**
     * @return BelongsTo<LegalRequirement, $this>
     */
    public function requirement(): BelongsTo
    {
        return $this->belongsTo(LegalRequirement::class, 'legal_requirement_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function evaluatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'evaluated_by_id');
    }

    public function resultLabel(): string
    {
        return self::RESULTS[$this->result] ?? $this->result;
    }
}
