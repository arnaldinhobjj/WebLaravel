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
     * @return HasMany<SupplierCertificate, $this>
     */
    public function certificates(): HasMany
    {
        return $this->hasMany(SupplierCertificate::class)->orderBy('expires_on');
    }

    /**
     * @return HasMany<SupplierRating, $this>
     */
    public function ratings(): HasMany
    {
        return $this->hasMany(SupplierRating::class);
    }

    /**
     * Average scores over every rating, or null when nobody has rated it.
     *
     * @return array{quality: float, delivery: float, price: float, overall: float, count: int}|null
     */
    public function scorecard(): ?array
    {
        $averages = $this->ratings()->toBase()
            ->selectRaw('count(*) as rating_count, avg(quality) as quality, avg(delivery) as delivery, avg(price) as price')
            ->first();

        if ($averages === null || (int) $averages->rating_count === 0) {
            return null;
        }

        $scores = [];
        foreach (array_keys(SupplierRating::CRITERIA) as $criterion) {
            $scores[$criterion] = round((float) $averages->{$criterion}, 1);
        }

        return [...$scores, 'overall' => self::overallScore(...array_values($scores)), 'count' => (int) $averages->rating_count];
    }

    /**
     * The overall score from the three averages, to one decimal place.
     */
    public static function overallScore(float $quality, float $delivery, float $price): float
    {
        return round(($quality + $delivery + $price) / 3, 1);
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
