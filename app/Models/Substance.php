<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\SubstanceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A hazardous substance kept on site (COSHH), with its hazards, where it is
 * stored, how to handle it, and when its assessment and safety data sheet
 * were last reviewed. Data sheets are attachments of type "substance".
 */
#[Fillable(['name', 'supplier', 'hazards', 'stored_at', 'quantity', 'used_for', 'controls', 'first_aid', 'reviewed_on', 'owner_id', 'archived_at'])]
class Substance extends Model
{
    /** @use HasFactory<SubstanceFactory> */
    use HasFactory;

    /**
     * The GHS hazard pictograms.
     *
     * @var array<string, string>
     */
    public const HAZARDS = [
        'explosive' => 'Explosive',
        'flammable' => 'Flammable',
        'oxidising' => 'Oxidising',
        'gas' => 'Gas under pressure',
        'corrosive' => 'Corrosive',
        'toxic' => 'Acute toxicity',
        'harmful' => 'Harmful or irritant',
        'health' => 'Serious health hazard',
        'environment' => 'Hazardous to the environment',
    ];

    /** @var array<string, string> */
    public const TABS = ['current' => 'In use', 'review' => 'Review due', 'archived' => 'No longer kept'];

    /** Assessments are reviewed at least this often. */
    public const REVIEW_EVERY_MONTHS = 12;

    /** Reviews falling due within this many days show under Review due. */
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
        return ['hazards' => 'array', 'owner_id' => 'integer', 'reviewed_on' => 'date', 'archived_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * Still kept, and never reviewed or due for review within 30 days.
     *
     * @param  Builder<Substance>  $query
     */
    public function scopeReviewDue(Builder $query): void
    {
        $cutoff = today()->addDays(self::DUE_SOON_DAYS)->subMonths(self::REVIEW_EVERY_MONTHS)->toDateString();
        $query->whereNull('archived_at')->where(fn (Builder $due) => $due->whereNull('reviewed_on')->orWhere('reviewed_on', '<=', $cutoff));
    }

    /**
     * @param  Builder<Substance>  $query
     */
    public function scopeInTab(Builder $query, string $tab): void
    {
        match ($tab) {
            'current' => $query->whereNull('archived_at'),
            'review' => $query->reviewDue(),
            'archived' => $query->whereNotNull('archived_at'),
            default => null,
        };
    }

    /**
     * @return list<string>
     */
    public function hazardLabels(): array
    {
        return array_values(array_map(fn (string $hazard): string => self::HAZARDS[$hazard] ?? $hazard, $this->hazards ?? []));
    }

    public function reviewDueOn(): ?CarbonInterface
    {
        return $this->reviewed_on?->copy()->addMonths(self::REVIEW_EVERY_MONTHS);
    }

    /**
     * "overdue", "soon" or null, for the review date.
     */
    public function reviewState(): ?string
    {
        $due = $this->reviewDueOn();

        return match (true) {
            $this->archived_at !== null => null,
            $due === null, $due->lt(today()) => 'overdue',
            $due->lte(today()->addDays(self::DUE_SOON_DAYS)) => 'soon',
            default => null,
        };
    }
}
