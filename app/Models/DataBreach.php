<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A personal data breach. Once assessed, one that risks people's rights is
 * reported to the regulator within REPORT_WITHIN_HOURS of being
 * discovered, and the people affected are told when the risk is high.
 */
#[Fillable(['title', 'discovered_at', 'description', 'data_affected', 'people_affected', 'risk', 'risk_reason', 'contained_at', 'reported_at', 'regulator_reference', 'late_reason', 'people_told_on', 'status', 'closed_on', 'lessons', 'reported_by_id', 'handled_by_id'])]
class DataBreach extends Model
{
    public const RISKS = [
        'unlikely' => 'Unlikely to risk anyone’s rights',
        'risk' => 'A risk to people’s rights',
        'high' => 'A high risk to people’s rights',
    ];

    public const TABS = ['open' => 'Open', 'closed' => 'Closed', 'mine' => 'Reported by me'];

    public const REPORT_WITHIN_HOURS = 72;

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
            'people_affected' => 'integer', 'reported_by_id' => 'integer', 'handled_by_id' => 'integer',
            'discovered_at' => 'datetime', 'contained_at' => 'datetime', 'reported_at' => 'datetime', 'people_told_on' => 'date', 'closed_on' => 'date',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reportedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function handledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by_id');
    }

    /**
     * Every breach for those who handle them, otherwise the ones they
     * reported.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (! $user->hasPermission('breaches.manage')) {
            $query->where('reported_by_id', $user->id);
        }
    }

    public function isVisibleTo(User $user): bool
    {
        return $user->hasPermission('breaches.manage') || $this->reported_by_id === $user->id;
    }

    public function reference(): string
    {
        return 'BR-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    public function riskLabel(): string
    {
        return $this->risk === null ? 'Not assessed yet' : (self::RISKS[$this->risk] ?? $this->risk);
    }

    public function reportBy(): CarbonInterface
    {
        return $this->discovered_at->copy()->addHours(self::REPORT_WITHIN_HOURS);
    }

    /**
     * Unassessed breaches count too: until someone decides otherwise, the
     * clock is running.
     */
    public function mayNeedReporting(): bool
    {
        return $this->risk === null || $this->mustBeReported();
    }

    public function mustBeReported(): bool
    {
        return in_array($this->risk, ['risk', 'high'], true);
    }

    public function mustTellPeople(): bool
    {
        return $this->risk === 'high';
    }

    /**
     * Still to report (or to assess) and past the deadline.
     */
    public function isReportOverdue(): bool
    {
        return $this->isOpen() && $this->reported_at === null && $this->mayNeedReporting() && $this->reportBy()->isPast();
    }

    /**
     * What still stands between it and closing, in words.
     *
     * @return list<string>
     */
    public function stillToDo(): array
    {
        return array_values(array_filter([
            $this->risk === null ? 'Assess the risk.' : null,
            $this->contained_at === null ? 'Record when it was contained.' : null,
            $this->mustBeReported() && $this->reported_at === null ? 'Report it to the regulator.' : null,
            $this->mustTellPeople() && $this->people_told_on === null ? 'Tell the people affected.' : null,
        ]));
    }
}
