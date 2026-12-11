<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A parcel going out by courier: asked for by anyone, booked by the
 * mailroom and followed until it's delivered.
 */
#[Fillable(['requested_by_id', 'recipient', 'address', 'postcode', 'phone', 'contents', 'parcels', 'weight_kg', 'service', 'needed_by', 'status', 'carrier', 'tracking_number', 'cost_cents', 'collection_on', 'booked_by_id', 'delivered_on', 'status_note'])]
class CourierBooking extends Model
{
    public const SERVICES = [
        'standard' => 'Standard (2–3 days)',
        'next_day' => 'Next working day',
        'timed' => 'Next day, before noon',
        'same_day' => 'Same day',
        'international' => 'International',
    ];

    public const STATUSES = [
        'requested' => 'Waiting to be booked',
        'booked' => 'Booked',
        'collected' => 'On its way',
        'delivered' => 'Delivered',
        'failed' => 'Not delivered',
        'cancelled' => 'Cancelled',
    ];

    /** @var list<string> */
    public const OPEN_STATUSES = ['requested', 'booked', 'collected'];

    /**
     * Carriers, with where to follow a tracking number.
     *
     * @var array<string, array{label: string, track: ?string}>
     */
    public const CARRIERS = [
        'dpd' => ['label' => 'DPD', 'track' => 'https://track.dpd.co.uk/parcels/'],
        'royal_mail' => ['label' => 'Royal Mail', 'track' => 'https://www.royalmail.com/track-your-item#/tracking-results/'],
        'parcelforce' => ['label' => 'Parcelforce', 'track' => 'https://www.parcelforce.com/track-trace?trackNumber='],
        'dhl' => ['label' => 'DHL', 'track' => 'https://www.dhl.com/gb-en/home/tracking/tracking-express.html?submit=1&tracking-id='],
        'ups' => ['label' => 'UPS', 'track' => 'https://www.ups.com/track?tracknum='],
        'other' => ['label' => 'Other', 'track' => null],
    ];

    public const TABS = ['open' => 'Open', 'closed' => 'Done', 'all' => 'All'];

    /** Days on its way before a parcel is chased. */
    public const CHASE_DAYS = 5;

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
            'requested_by_id' => 'integer', 'booked_by_id' => 'integer', 'parcels' => 'integer', 'cost_cents' => 'integer',
            'weight_kg' => 'decimal:2', 'needed_by' => 'date', 'collection_on' => 'date', 'delivered_on' => 'date',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function bookedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'booked_by_id');
    }

    /**
     * Those who book couriers see every booking; everyone else sees their own.
     *
     * @param  Builder<CourierBooking>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (! $user->hasPermission('couriers.edit')) {
            $query->where('requested_by_id', $user->id);
        }
    }

    /**
     * @param  Builder<CourierBooking>  $query
     */
    public function scopeInTab(Builder $query, string $tab): void
    {
        match ($tab) {
            'open' => $query->whereIn('status', self::OPEN_STATUSES),
            'closed' => $query->whereNotIn('status', self::OPEN_STATUSES),
            default => null,
        };
    }

    public function isVisibleTo(User $user): bool
    {
        return $user->hasPermission('couriers.edit') || $this->requested_by_id === $user->id;
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    /**
     * Booked for a collection day that has passed without it being picked up.
     */
    public function missedCollection(): bool
    {
        return $this->status === 'booked' && $this->collection_on !== null && $this->collection_on->lt(today());
    }

    /**
     * Picked up more than CHASE_DAYS ago and not yet delivered.
     */
    public function needsChasing(): bool
    {
        return $this->status === 'collected' && $this->collection_on !== null && $this->collection_on->lt(today()->subDays(self::CHASE_DAYS));
    }

    public function carrierLabel(): ?string
    {
        return $this->carrier === null ? null : (self::CARRIERS[$this->carrier]['label'] ?? $this->carrier);
    }

    /**
     * Where to follow the parcel on the carrier's site, if it has one.
     */
    public function trackingUrl(): ?string
    {
        $base = self::CARRIERS[$this->carrier ?? '']['track'] ?? null;

        return $base !== null && filled($this->tracking_number) ? $base.rawurlencode($this->tracking_number) : null;
    }

    /**
     * "CB-0042", as written on the parcel.
     */
    public function number(): string
    {
        return 'CB-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }
}
