<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A parking ticket, fixed penalty or unpaid toll sent for one of our vehicles.
 */
#[Fillable(['vehicle_id', 'registration', 'kind', 'issuer', 'reference', 'issued_on', 'offence', 'location', 'amount_cents', 'discounted_cents', 'discount_until', 'due_on', 'driver_id', 'status', 'paid_on', 'paid_cents', 'recharged', 'notes', 'recorded_by_id'])]
class PenaltyCharge extends Model
{
    public const KINDS = [
        'council' => 'Council penalty charge notice',
        'private' => 'Private parking charge',
        'police' => 'Fixed penalty notice',
        'toll' => 'Toll or clean air charge',
    ];

    public const STATUSES = [
        'open' => 'To pay',
        'appealed' => 'Appealed',
        'paid' => 'Paid',
        'cancelled' => 'Cancelled',
    ];

    public const TABS = ['open' => 'Open', 'paid' => 'Paid', 'all' => 'All'];

    /** Days before the discount ends that it's flagged. */
    public const DISCOUNT_WARNING_DAYS = 3;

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
            'vehicle_id' => 'integer', 'driver_id' => 'integer', 'recorded_by_id' => 'integer',
            'amount_cents' => 'integer', 'discounted_cents' => 'integer', 'paid_cents' => 'integer', 'recharged' => 'boolean',
            'issued_on' => 'date', 'discount_until' => 'date', 'due_on' => 'date', 'paid_on' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Vehicle, $this>
     */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    /**
     * People who run the fleet see every charge; everyone else the ones
     * they were driving for.
     *
     * @param  Builder<PenaltyCharge>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (! $user->hasPermission('penalty_charges.create')) {
            $query->where('driver_id', $user->id);
        }
    }

    /**
     * @param  Builder<PenaltyCharge>  $query
     */
    public function scopeInTab(Builder $query, string $tab): void
    {
        match ($tab) {
            'open' => $query->whereIn('status', ['open', 'appealed']),
            'paid' => $query->where('status', 'paid'),
            default => null,
        };
    }

    public function isOpen(): bool
    {
        return in_array($this->status, ['open', 'appealed'], true);
    }

    /**
     * The discount still applies today.
     */
    public function hasDiscount(): bool
    {
        return $this->discounted_cents !== null && $this->discount_until !== null && $this->discount_until->gte(today());
    }

    /**
     * What it costs to pay today.
     */
    public function amountDueCents(): int
    {
        return $this->hasDiscount() ? $this->discounted_cents : $this->amount_cents;
    }

    /**
     * The discount ends within a few days and it hasn't been paid.
     */
    public function discountEndingSoon(): bool
    {
        return $this->status === 'open' && $this->hasDiscount() && $this->discount_until->lte(today()->addDays(self::DISCOUNT_WARNING_DAYS));
    }

    public function isOverdue(): bool
    {
        return $this->status === 'open' && $this->due_on !== null && $this->due_on->lt(today());
    }
}
