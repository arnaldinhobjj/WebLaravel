<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Software paid for by the month or year, until it is cancelled.
 */
#[Fillable(['name', 'vendor', 'supplier_id', 'owner_id', 'category', 'billing', 'cost_cents', 'seats_total', 'seats_used', 'renews_on', 'auto_renews', 'notice_days', 'status', 'cancelled_on', 'notes'])]
class SoftwareSubscription extends Model
{
    public const CATEGORIES = [
        'productivity' => 'Email, documents and chat',
        'finance' => 'Finance and payroll',
        'people' => 'HR and people',
        'design' => 'Design and drawing',
        'operations' => 'Operations and logistics',
        'security' => 'Security and IT',
        'other' => 'Other',
    ];

    public const BILLING = ['monthly' => 'Monthly', 'annual' => 'Yearly'];

    /** Days ahead that count as renewing soon. */
    public const SOON_DAYS = 60;

    /** Used licences below this share of those paid for are flagged. */
    public const UNDERUSED_SHARE = 0.8;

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
            'supplier_id' => 'integer', 'owner_id' => 'integer', 'cost_cents' => 'integer', 'seats_total' => 'integer', 'seats_used' => 'integer',
            'notice_days' => 'integer', 'auto_renews' => 'boolean', 'renews_on' => 'date', 'cancelled_on' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * @param  Builder<SoftwareSubscription>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', 'active');
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function annualCents(): int
    {
        return $this->billing === 'monthly' ? $this->cost_cents * 12 : $this->cost_cents;
    }

    public function monthlyCents(): int
    {
        return $this->billing === 'monthly' ? $this->cost_cents : intdiv($this->cost_cents + 6, 12);
    }

    /**
     * The last day to give notice before it renews.
     */
    public function noticeBy(): CarbonInterface
    {
        return $this->renews_on->copy()->subDays($this->notice_days);
    }

    public function renewsSoon(): bool
    {
        return $this->isActive() && $this->renews_on->lte(today()->addDays(self::SOON_DAYS));
    }

    /**
     * Active and past its renewal date without it being rolled on.
     */
    public function isLapsed(): bool
    {
        return $this->isActive() && $this->renews_on->lt(today());
    }

    /**
     * Paid-for licences nobody uses, when both counts are known.
     */
    public function unusedSeats(): ?int
    {
        return $this->seats_total !== null && $this->seats_used !== null ? max(0, $this->seats_total - $this->seats_used) : null;
    }

    public function isUnderused(): bool
    {
        return $this->isActive() && $this->seats_total && $this->seats_used !== null && $this->seats_used < $this->seats_total * self::UNDERUSED_SHARE;
    }

    /**
     * The renewal date one billing period on.
     */
    public function nextRenewal(): CarbonInterface
    {
        return $this->billing === 'monthly' ? $this->renews_on->copy()->addMonthNoOverflow() : $this->renews_on->copy()->addYearNoOverflow();
    }
}
