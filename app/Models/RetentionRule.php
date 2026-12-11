<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One line of the retention schedule: a kind of record, how long it's
 * kept and from when, and how it's got rid of. Reviewed every year, and,
 * when it says how often, disposed of on a cycle.
 */
#[Fillable(['record', 'category', 'keep_months', 'from_event', 'reason', 'disposal', 'dispose_every_months', 'owner_id', 'last_reviewed_on'])]
class RetentionRule extends Model
{
    public const CATEGORIES = [
        'employment' => 'Employment',
        'finance' => 'Finance',
        'health_safety' => 'Health and safety',
        'customers' => 'Customers',
        'suppliers' => 'Suppliers',
        'security' => 'Security and CCTV',
        'other' => 'Other',
    ];

    public const DISPOSALS = [
        'shred' => 'Confidential shredding',
        'delete' => 'Secure deletion',
        'anonymise' => 'Anonymise',
        'archive' => 'Archive permanently',
        'return' => 'Return to the owner',
    ];

    public const REVIEW_EVERY_MONTHS = 12;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['keep_months' => 'integer', 'dispose_every_months' => 'integer', 'owner_id' => 'integer', 'last_reviewed_on' => 'date'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * @return HasMany<RetentionDisposal, $this>
     */
    public function disposals(): HasMany
    {
        return $this->hasMany(RetentionDisposal::class);
    }

    /**
     * @return HasOne<RetentionDisposal, $this>
     */
    public function lastDisposal(): HasOne
    {
        return $this->hasOne(RetentionDisposal::class)->ofMany(['disposed_on' => 'max', 'id' => 'max']);
    }

    public static function periodLabel(int $months): string
    {
        return $months % 12 === 0
            ? ($months / 12).' '.str('year')->plural($months / 12)
            : $months.' '.str('month')->plural($months);
    }

    public function keepLabel(): string
    {
        return self::periodLabel($this->keep_months);
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? $this->category;
    }

    public function disposalLabel(): string
    {
        return self::DISPOSALS[$this->disposal] ?? $this->disposal;
    }

    public function reviewDueOn(): CarbonInterface
    {
        return $this->last_reviewed_on?->copy()->addMonthsNoOverflow(self::REVIEW_EVERY_MONTHS) ?? $this->created_at->copy()->startOfDay();
    }

    public function isReviewDue(): bool
    {
        return ! $this->reviewDueOn()->isFuture();
    }

    /**
     * When the next disposal run is due, for rules with a cycle: a cycle
     * after the last one, or now when there hasn't been one.
     */
    public function nextDisposalOn(): ?CarbonInterface
    {
        if (! $this->dispose_every_months) {
            return null;
        }

        return $this->lastDisposal?->disposed_on->copy()->addMonthsNoOverflow($this->dispose_every_months) ?? $this->created_at->copy()->startOfDay();
    }

    public function isDisposalDue(): bool
    {
        $next = $this->nextDisposalOn();

        return $next !== null && ! $next->isFuture();
    }

    public function mayRecordDisposalsBy(User $user): bool
    {
        return $user->hasPermission('retention.edit') || $this->owner_id === $user->id;
    }
}
