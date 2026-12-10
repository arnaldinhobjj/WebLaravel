<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A claim on an insurance policy, from the incident to settlement.
 */
#[Fillable(['insurance_policy_id', 'incident_on', 'description', 'estimate_cents', 'status', 'claim_reference', 'submitted_on', 'settled_cents', 'closed_on', 'outcome_note', 'recorded_by_id'])]
class InsuranceClaim extends Model
{
    public const STATUSES = [
        'open' => 'Not yet made',
        'submitted' => 'With the insurer',
        'settled' => 'Settled',
        'rejected' => 'Turned down',
        'withdrawn' => 'Withdrawn',
    ];

    /** @var list<string> */
    public const OPEN_STATUSES = ['open', 'submitted'];

    /** Days a claim can sit before it is chased. */
    public const CHASE_DAYS = 30;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'insurance_policy_id' => 'integer', 'estimate_cents' => 'integer', 'settled_cents' => 'integer', 'recorded_by_id' => 'integer',
            'incident_on' => 'date', 'submitted_on' => 'date', 'closed_on' => 'date',
        ];
    }

    /**
     * @return BelongsTo<InsurancePolicy, $this>
     */
    public function policy(): BelongsTo
    {
        return $this->belongsTo(InsurancePolicy::class, 'insurance_policy_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_id');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    /**
     * Not made within CHASE_DAYS of the incident, or with the insurer for
     * CHASE_DAYS without an answer.
     */
    public function needsChasing(): bool
    {
        return match ($this->status) {
            'open' => $this->incident_on->lt(today()->subDays(self::CHASE_DAYS)),
            'submitted' => $this->submitted_on !== null && $this->submitted_on->lt(today()->subDays(self::CHASE_DAYS)),
            default => false,
        };
    }
}
