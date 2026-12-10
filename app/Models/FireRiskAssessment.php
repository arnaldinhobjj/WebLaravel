<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A fire risk assessment of a building: who did it, the overall risk it
 * found, when it must be reviewed, and the actions it raised. The newest
 * one for a building is the one in force.
 */
#[Fillable(['building_id', 'assessed_on', 'assessor', 'risk_level', 'review_months', 'summary', 'user_id'])]
class FireRiskAssessment extends Model
{
    /** @var array<string, string> */
    public const RISK_LEVELS = [
        'trivial' => 'Trivial',
        'tolerable' => 'Tolerable',
        'moderate' => 'Moderate',
        'substantial' => 'Substantial',
        'intolerable' => 'Intolerable',
    ];

    /** @var array<int, string> */
    public const REVIEW_MONTHS = [12 => 'Every year', 6 => 'Every 6 months (higher risk)', 24 => 'Every 2 years (low risk, little change)'];

    public const DUE_SOON_DAYS = 30;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['building_id' => 'integer', 'assessed_on' => 'date', 'review_months' => 'integer', 'user_id' => 'integer'];
    }

    /**
     * @return BelongsTo<Building, $this>
     */
    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Open actions first, soonest due first; then the done ones.
     *
     * @return HasMany<FireRiskAction, $this>
     */
    public function actions(): HasMany
    {
        return $this->hasMany(FireRiskAction::class)->orderByRaw('case when done_on is null then 0 else 1 end')->orderBy('due_on')->orderBy('id');
    }

    /**
     * The assessment in force for each building, keyed by building id, with
     * the actions the building's earlier assessments left open: a
     * reassessment doesn't close them.
     *
     * @return Collection<int, FireRiskAssessment>
     */
    public static function currentByBuilding(): Collection
    {
        return self::with(['actions'])->orderByDesc('assessed_on')->orderByDesc('id')->get()
            ->groupBy('building_id')
            ->map(fn (Collection $assessments): self => $assessments->first()->setRelation(
                'earlierOpenActions',
                new Collection($assessments->slice(1)->flatMap(fn (self $earlier): Collection => $earlier->openActions()->each(fn (FireRiskAction $action) => $action->setRelation('assessment', $earlier)))
                    ->sortBy(fn (FireRiskAction $action): string => $action->due_on->format('Ymd').sprintf('%010d', $action->id))->values()->all()),
            ));
    }

    /**
     * Loads the actions the building's other assessments left open, for
     * the assessment in force.
     */
    public function loadEarlierOpenActions(): self
    {
        return $this->setRelation('earlierOpenActions', FireRiskAction::with('assessment')->whereNull('done_on')
            ->whereIn('fire_risk_assessment_id', self::where('building_id', $this->building_id)->whereKeyNot($this->id)->select('id'))
            ->orderBy('due_on')->orderBy('id')->get());
    }

    /**
     * Open actions from the building's earlier assessments; empty unless
     * loaded by currentByBuilding() or loadEarlierOpenActions().
     *
     * @return Collection<int, FireRiskAction>
     */
    public function earlierOpenActions(): Collection
    {
        return $this->relationLoaded('earlierOpenActions') ? $this->getRelation('earlierOpenActions') : new Collection;
    }

    /**
     * Its own open actions and those its building's earlier assessments left.
     *
     * @return Collection<int, FireRiskAction>
     */
    public function outstandingActions(): Collection
    {
        return $this->openActions()->concat($this->earlierOpenActions())->values();
    }

    public function reviewDueOn(): CarbonInterface
    {
        return $this->assessed_on->copy()->addMonthsNoOverflow($this->review_months);
    }

    /**
     * overdue (past its review date), due (within DUE_SOON_DAYS) or ok.
     */
    public function reviewStatus(): string
    {
        $due = $this->reviewDueOn();

        return match (true) {
            $due->lt(today()) => 'overdue',
            $due->lte(today()->addDays(self::DUE_SOON_DAYS)) => 'due',
            default => 'ok',
        };
    }

    /**
     * @return Collection<int, FireRiskAction>
     */
    public function openActions(): Collection
    {
        return $this->actions->whereNull('done_on')->values();
    }

    public function overdueActionCount(): int
    {
        return $this->outstandingActions()->filter(fn (FireRiskAction $action): bool => $action->isOverdue())->count();
    }

    public function isHighRisk(): bool
    {
        return in_array($this->risk_level, ['substantial', 'intolerable'], true);
    }
}
