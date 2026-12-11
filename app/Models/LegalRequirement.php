<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A law or regulation that applies, how it applies, and who keeps an eye
 * on it. Compliance is evaluated every evaluate_every_months.
 */
#[Fillable(['title', 'area', 'applies_how', 'owner_id', 'evaluate_every_months'])]
class LegalRequirement extends Model
{
    public const AREAS = [
        'health_safety' => 'Health and safety',
        'fire' => 'Fire',
        'environment' => 'Environment',
        'employment' => 'Employment',
        'data' => 'Data protection',
        'transport' => 'Transport',
        'other' => 'Other',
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
        return ['owner_id' => 'integer', 'evaluate_every_months' => 'integer'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * @return HasMany<LegalEvaluation, $this>
     */
    public function evaluations(): HasMany
    {
        return $this->hasMany(LegalEvaluation::class);
    }

    /**
     * @return HasOne<LegalEvaluation, $this>
     */
    public function latestEvaluation(): HasOne
    {
        return $this->hasOne(LegalEvaluation::class)->ofMany(['evaluated_on' => 'max', 'id' => 'max']);
    }

    public function areaLabel(): string
    {
        return self::AREAS[$this->area] ?? $this->area;
    }

    /**
     * Due a cycle after the last evaluation; straight away when there
     * hasn't been one.
     */
    public function evaluationDueOn(): CarbonInterface
    {
        return $this->latestEvaluation?->evaluated_on->copy()->addMonthsNoOverflow($this->evaluate_every_months) ?? $this->created_at->copy()->startOfDay();
    }

    public function isEvaluationDue(): bool
    {
        return ! $this->evaluationDueOn()->isFuture();
    }

    /**
     * Not fully compliant at the last evaluation.
     */
    public function isFallingShort(): bool
    {
        return in_array($this->latestEvaluation?->result, ['partly', 'not'], true);
    }

    public function mayBeEvaluatedBy(User $user): bool
    {
        return $user->hasPermission('legal.edit') || $this->owner_id === $user->id;
    }
}
