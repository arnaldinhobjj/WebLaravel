<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Someone who needs a kind of health surveillance, e.g. hearing checks
 * because they work in a noisy area.
 */
#[Fillable(['user_id', 'kind', 'reason'])]
class HealthSurveillanceEnrolment extends Model
{
    /** Days before the next check that it shows as due. */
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
        return ['user_id' => 'integer'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Sets each enrolment's lastCheck relation: their latest check of that kind.
     *
     * @param  Collection<int, self>  $enrolments
     * @return Collection<int, self>
     */
    public static function withLastChecks(Collection $enrolments): Collection
    {
        $latest = HealthSurveillanceCheck::whereIn('user_id', $enrolments->pluck('user_id')->unique())
            ->orderBy('checked_on')->orderBy('id')->get()
            ->keyBy(fn (HealthSurveillanceCheck $check): string => $check->user_id.':'.$check->kind);

        return $enrolments->each(fn (self $enrolment) => $enrolment->setRelation('lastCheck', $latest->get($enrolment->user_id.':'.$enrolment->kind)));
    }

    public function lastCheck(): ?HealthSurveillanceCheck
    {
        return $this->getRelation('lastCheck');
    }

    /**
     * refer (the last check referred them on), never, overdue, due or ok.
     */
    public function status(): string
    {
        $check = $this->lastCheck();

        return match (true) {
            $check === null => 'never',
            $check->outcome === 'refer' => 'refer',
            $check->next_due_on->lt(today()) => 'overdue',
            $check->next_due_on->lte(today()->addDays(self::DUE_SOON_DAYS)) => 'due',
            default => 'ok',
        };
    }
}
