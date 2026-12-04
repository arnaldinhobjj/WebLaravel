<?php

namespace App\Models;

use Database\Factories\SupplierFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A company Fort Vale buys from. Only approved suppliers can be ordered from:
 * "on hold" pauses new orders for a while, "blocked" stops them for good.
 */
#[Fillable(['name', 'category', 'status', 'contact_name', 'email', 'phone', 'account_number', 'notes'])]
class Supplier extends Model
{
    /** @use HasFactory<SupplierFactory> */
    use HasFactory;

    public const CATEGORIES = [
        'parts' => 'Parts and materials',
        'services' => 'Services and contractors',
        'safety' => 'Safety equipment',
        'it' => 'IT and electronics',
        'facilities' => 'Facilities and cleaning',
        'other' => 'Other',
    ];

    public const STATUSES = ['approved' => 'Approved', 'on_hold' => 'On hold', 'blocked' => 'Blocked'];

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return HasMany<PurchaseOrder, $this>
     */
    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    /**
     * Deliveries from this supplier.
     *
     * @return HasMany<Shipment, $this>
     */
    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class)->orderByDesc('id');
    }

    /**
     * @return HasMany<Contract, $this>
     */
    public function contracts(): HasMany
    {
        return $this->hasMany(Contract::class);
    }

    /**
     * Whether new purchase orders may go to this supplier.
     */
    public function canBeOrderedFrom(): bool
    {
        return $this->status === 'approved';
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? ucfirst($this->category);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst($this->status);
    }
}
