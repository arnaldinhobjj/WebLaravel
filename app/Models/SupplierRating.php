<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Someone's scores for a supplier, from 1 (poor) to 5 (excellent), usually
 * for one purchase order once it has arrived.
 */
#[Fillable(['supplier_id', 'purchase_order_id', 'user_id', 'quality', 'delivery', 'price', 'comment'])]
class SupplierRating extends Model
{
    /** What is scored, as column => label. */
    public const CRITERIA = ['quality' => 'Quality', 'delivery' => 'Delivery', 'price' => 'Price'];

    /** @var array<int, string> */
    public const SCORES = [5 => 'Excellent', 4 => 'Good', 3 => 'OK', 2 => 'Poor', 1 => 'Bad'];

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['supplier_id' => 'integer', 'purchase_order_id' => 'integer', 'user_id' => 'integer', 'quality' => 'integer', 'delivery' => 'integer', 'price' => 'integer'];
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
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The three scores averaged, to one decimal place.
     */
    public function overall(): float
    {
        return round(($this->quality + $this->delivery + $this->price) / 3, 1);
    }
}
