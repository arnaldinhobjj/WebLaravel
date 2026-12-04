<?php

namespace App\Models;

use Database\Factories\ShipmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A delivery coming in (often for a purchase order) or a consignment going
 * out: who carries it, the tracking number, when it is expected and when it
 * arrived. Receiving one for an approved purchase order marks that order received.
 */
#[Fillable(['direction', 'title', 'status', 'supplier_id', 'purchase_order_id', 'building_id', 'counterparty', 'carrier', 'tracking_number', 'packages', 'expected_on', 'arrived_at', 'handled_by_id', 'created_by_id', 'notes'])]
class Shipment extends Model
{
    /** @use HasFactory<ShipmentFactory> */
    use HasFactory;

    public const DIRECTIONS = ['inbound' => 'Inbound', 'outbound' => 'Outbound'];

    public const STATUSES = ['booked' => 'Booked', 'in_transit' => 'In transit', 'arrived' => 'Arrived', 'cancelled' => 'Cancelled'];

    /** Shipments still on their way. */
    public const OPEN_STATUSES = ['booked', 'in_transit'];

    public const TABS = ['today' => 'Today', 'expected' => 'Expected', 'late' => 'Late', 'done' => 'Done', 'all' => 'All'];

    /**
     * Tracking pages of well-known carriers; `{number}` is the tracking number.
     *
     * @var array<string, string>
     */
    public const TRACKING_URLS = [
        'dhl' => 'https://www.dhl.com/global-en/home/tracking/tracking-express.html?submit=1&tracking-id={number}',
        'ups' => 'https://www.ups.com/track?tracknum={number}',
        'fedex' => 'https://www.fedex.com/fedextrack/?trknbr={number}',
        'dpd' => 'https://track.dpd.co.uk/parcels/{number}',
        'royal mail' => 'https://www.royalmail.com/track-your-item#/tracking-results/{number}',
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
        return [
            'supplier_id' => 'integer',
            'purchase_order_id' => 'integer',
            'building_id' => 'integer',
            'packages' => 'integer',
            'handled_by_id' => 'integer',
            'created_by_id' => 'integer',
            'expected_on' => 'date',
            'arrived_at' => 'datetime',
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
     * @return BelongsTo<PurchaseOrder, $this>
     */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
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
    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by_id');
    }

    /**
     * @param  Builder<Shipment>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', self::OPEN_STATUSES);
    }

    /**
     * Today: still to come today or arrived today. Late: still to come after
     * the expected day.
     *
     * @param  Builder<Shipment>  $query
     */
    public function scopeInTab(Builder $query, string $tab): void
    {
        match ($tab) {
            'today' => $query->where(fn (Builder $either) => $either
                ->where(fn (Builder $coming) => $coming->open()->whereDate('expected_on', today()))
                ->orWhere(fn (Builder $arrived) => $arrived->where('status', 'arrived')->where('arrived_at', '>=', today()))),
            'expected' => $query->open(),
            'late' => $query->open()->whereDate('expected_on', '<', today()),
            'done' => $query->whereNotIn('status', self::OPEN_STATUSES),
            default => null,
        };
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    public function isLate(): bool
    {
        return $this->isOpen() && $this->expected_on !== null && $this->expected_on->lt(today());
    }

    public function isInbound(): bool
    {
        return $this->direction === 'inbound';
    }

    /**
     * "Received" for deliveries coming in, "Delivered" for ones going out.
     */
    public function statusLabel(): string
    {
        if ($this->status === 'arrived') {
            return $this->isInbound() ? 'Received' : 'Delivered';
        }

        return self::STATUSES[$this->status] ?? ucfirst($this->status);
    }

    /**
     * Where the parcel can be tracked, for carriers Fort Vale knows.
     */
    public function trackingUrl(): ?string
    {
        $pattern = self::TRACKING_URLS[mb_strtolower(trim((string) $this->carrier))] ?? null;

        return $pattern === null || $this->tracking_number === null ? null : str_replace('{number}', rawurlencode($this->tracking_number), $pattern);
    }

    /**
     * Who it comes from or goes to: the supplier, or the name typed in.
     */
    public function partyLabel(): ?string
    {
        return $this->supplier?->name ?? $this->counterparty;
    }

    /**
     * Marks it arrived (received or delivered) now. An inbound shipment for an
     * approved purchase order also marks that order received.
     */
    public function markArrived(User $actor): void
    {
        $this->update(['status' => 'arrived', 'arrived_at' => now(), 'handled_by_id' => $actor->id]);

        $order = $this->purchaseOrder;
        if ($this->isInbound() && $order !== null && $order->status === 'approved') {
            if ($order->hasStockToBookIn()) {
                $order->notes()->create(['user_id' => $actor->id, 'change' => "noted shipment #{$this->id} arrived; book the stock in"]);
            } else {
                $order->move('receive', $actor, "Arrived with shipment #{$this->id}.");
            }
        }
    }
}
