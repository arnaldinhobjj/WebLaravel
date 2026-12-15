<?php

namespace App\Models;

use Database\Factories\PurchaseOrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

/**
 * An order to a supplier, with priced lines. It goes draft → submitted →
 * approved or rejected → received, and can be cancelled until it arrives.
 * Someone with the approve permission decides, but never on their own order.
 */
#[Fillable(['title', 'supplier_id', 'status', 'requested_by_id', 'decided_by_id', 'work_order_id', 'needed_by', 'description', 'total_cents', 'submitted_at', 'decided_at', 'received_at'])]
class PurchaseOrder extends Model
{
    /** @use HasFactory<PurchaseOrderFactory> */
    use HasFactory;

    public const STATUSES = [
        'draft' => 'Draft',
        'submitted' => 'Waiting for approval',
        'approved' => 'Approved',
        'rejected' => 'Rejected',
        'received' => 'Received',
        'cancelled' => 'Cancelled',
    ];

    /** Orders that are not finished with yet. */
    public const OPEN_STATUSES = ['draft', 'submitted', 'approved'];

    /**
     * Each way an order can move: from which statuses, to which, and how it reads on the timeline.
     *
     * @var array<string, array{from: list<string>, to: string, said: string}>
     */
    public const MOVES = [
        'submit' => ['from' => ['draft'], 'to' => 'submitted', 'said' => 'submitted it for approval'],
        'reopen' => ['from' => ['submitted', 'rejected'], 'to' => 'draft', 'said' => 'took it back to draft'],
        'approve' => ['from' => ['submitted'], 'to' => 'approved', 'said' => 'approved it'],
        'reject' => ['from' => ['submitted'], 'to' => 'rejected', 'said' => 'rejected it'],
        'receive' => ['from' => ['approved'], 'to' => 'received', 'said' => 'marked it as received'],
        'cancel' => ['from' => ['draft', 'submitted', 'approved'], 'to' => 'cancelled', 'said' => 'cancelled it'],
    ];

    public const TABS = ['open' => 'Open', 'approve' => 'To approve', 'mine' => 'Mine', 'closed' => 'Closed', 'all' => 'All'];

    /** Amounts such as "12", "12.5" or "1,250.00". */
    public const PRICE_PATTERN = '/^\d{1,3}(,?\d{3}){0,3}(\.\d{1,2})?$/';

    /** The most lines one order can have. */
    public const MAX_LINES = 30;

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
            'requested_by_id' => 'integer',
            'decided_by_id' => 'integer',
            'work_order_id' => 'integer',
            'total_cents' => 'integer',
            'needed_by' => 'date',
            'submitted_at' => 'datetime',
            'decided_at' => 'datetime',
            'received_at' => 'datetime',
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
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by_id');
    }

    /**
     * @return BelongsTo<WorkOrder, $this>
     */
    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    /**
     * @return HasOne<SupplierRating, $this>
     */
    public function rating(): HasOne
    {
        return $this->hasOne(SupplierRating::class);
    }

    /**
     * @return HasMany<PurchaseOrderLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseOrderLine::class)->orderBy('position')->orderBy('id');
    }

    /**
     * The supplier's invoices for this order.
     *
     * @return HasMany<Invoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class)->orderBy('id');
    }

    /**
     * Deliveries of this order.
     *
     * @return HasMany<Shipment, $this>
     */
    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class)->orderByDesc('id');
    }

    /**
     * @return HasMany<PurchaseOrderNote, $this>
     */
    public function notes(): HasMany
    {
        return $this->hasMany(PurchaseOrderNote::class)->orderBy('id');
    }

    /**
     * @param  Builder<PurchaseOrder>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', self::OPEN_STATUSES);
    }

    /**
     * @param  Builder<PurchaseOrder>  $query
     */
    public function scopeInTab(Builder $query, string $tab, User $me): void
    {
        match ($tab) {
            'approve' => $query->where('status', 'submitted')->where(fn (Builder $others) => $others->whereNull('requested_by_id')->orWhere('requested_by_id', '!=', $me->id)),
            'mine' => $query->where('requested_by_id', $me->id),
            'closed' => $query->whereNotIn('status', self::OPEN_STATUSES),
            'all' => null,
            default => $query->open(),
        };
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst($this->status);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    public function isLate(): bool
    {
        return $this->isOpen() && $this->needed_by !== null && $this->needed_by->lt(today());
    }

    public function isRequestedBy(User $person): bool
    {
        return $this->requested_by_id !== null && $this->requested_by_id === $person->id;
    }

    /**
     * The title and lines can change while it is a draft, by whoever asked
     * for it or anyone who edits purchase orders.
     */
    public function canBeChangedBy(User $person): bool
    {
        return $this->status === 'draft' && ($this->isRequestedBy($person) || $person->hasPermission('purchase_orders.edit'));
    }

    /**
     * Whether this person may make this move now. Approvers decide on other
     * people's orders only; everything else is for the requester or editors.
     */
    public function allows(string $move, User $person): bool
    {
        if (! in_array($this->status, self::MOVES[$move]['from'] ?? [], true)) {
            return false;
        }

        if (in_array($move, ['approve', 'reject'], true)) {
            return $person->hasPermission('purchase_orders.approve') && ! $this->isRequestedBy($person);
        }

        return $this->isRequestedBy($person) || $person->hasPermission('purchase_orders.edit');
    }

    /**
     * Whether stock lines still have units to book into a warehouse. Such an
     * order is received through goods receiving, not by marking it received.
     */
    public function hasStockToBookIn(): bool
    {
        return $this->lines()->whereNotNull('stock_item_id')->whereColumn('received_quantity', '<', 'quantity')->exists();
    }

    /**
     * Makes the move, stamps when it happened and logs it on the timeline,
     * with the note (such as why it was rejected) when there is one. The move
     * only happens if the order is still in a status it can be made from, so
     * a double click or two approvers at once make it once; false when
     * someone else has already moved it.
     */
    public function move(string $move, User $actor, ?string $note = null): bool
    {
        $changes = ['status' => self::MOVES[$move]['to']] + match ($move) {
            'submit' => ['submitted_at' => now()],
            'approve', 'reject' => ['decided_at' => now(), 'decided_by_id' => $actor->id],
            'receive' => ['received_at' => now()],
            'reopen' => ['submitted_at' => null, 'decided_at' => null, 'decided_by_id' => null],
            default => [],
        };

        return DB::connection($this->getConnectionName())->transaction(function () use ($move, $actor, $note, $changes): bool {
            $attributes = $this->newInstance()->forceFill($changes)->getAttributes();
            $moved = self::whereKey($this->id)->whereIn('status', self::MOVES[$move]['from'])->update([...$attributes, 'updated_at' => now()]);
            if ($moved === 0) {
                return false;
            }
            $this->forceFill($changes)->syncOriginal();

            if ($move === 'receive') {
                $this->lines()->whereColumn('received_quantity', '<', 'quantity')->update(['received_quantity' => DB::raw('quantity')]);
            }

            $this->notes()->create(['user_id' => $actor->id, 'change' => self::MOVES[$move]['said'], 'body' => $note]);

            return true;
        });
    }

    /**
     * Replaces the lines and stores the new total.
     *
     * @param  list<array{description: string, stock_item_id?: ?int, quantity: int, unit_price_cents: int}>  $lines
     */
    public function replaceLines(array $lines): void
    {
        $this->lines()->delete();
        foreach (array_values($lines) as $position => $line) {
            $this->lines()->create($line + ['position' => $position]);
        }

        $this->update(['total_cents' => array_sum(array_map(fn (array $line): int => $line['quantity'] * $line['unit_price_cents'], $lines))]);
    }

    /**
     * Books in what arrived: each line's count goes up, lines for stock items
     * come into the warehouse, and once everything is here the order is
     * received. Returns how many units were booked in.
     *
     * @param  array<int, int>  $quantities  how many arrived now, by line id
     */
    public function receiveGoods(array $quantities, ?Warehouse $warehouse, User $actor): int
    {
        return DB::connection($this->getConnectionName())->transaction(function () use ($quantities, $warehouse, $actor): int {
            [$booked, $units] = [[], 0];
            foreach ($this->lines()->with('stockItem')->lockForUpdate()->get() as $line) {
                $arrived = min($quantities[$line->id] ?? 0, $line->outstanding());
                if ($arrived <= 0) {
                    continue;
                }

                $line->increment('received_quantity', $arrived);
                if ($line->stockItem !== null && $warehouse !== null) {
                    $line->stockItem->record('in', $warehouse->id, $arrived, null, "Purchase order #{$this->id}: {$this->title}", $actor, purchaseOrderId: $this->id);
                }
                $booked[] = "{$arrived} × {$line->description}";
                $units += $arrived;
            }

            if ($booked === []) {
                return 0;
            }

            $where = $warehouse !== null && $this->lines()->whereNotNull('stock_item_id')->exists() ? " into {$warehouse->name}" : '';
            $this->notes()->create(['user_id' => $actor->id, 'change' => str('booked in '.implode(', ', $booked).$where)->limit(250)->value()]);

            if ($this->lines()->whereColumn('received_quantity', '<', 'quantity')->doesntExist()) {
                $this->move('receive', $actor);
            }

            return $units;
        });
    }

    /**
     * Whether some of the order has arrived but not all of it.
     */
    public function isPartlyReceived(): bool
    {
        return $this->status === 'approved' && $this->lines->contains(fn (PurchaseOrderLine $line): bool => $line->received_quantity > 0);
    }

    /**
     * An amount in cents as money, such as "£1,250.00".
     */
    public static function money(int $cents): string
    {
        return config('fortvale.currency', '£').number_format($cents / 100, 2);
    }

    /**
     * A typed price such as "12.5" or "1,250.00" in cents, without floating point.
     */
    public static function parseCents(string $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', str_replace([',', ' '], '', trim($amount)), 2), 2, '');

        return (int) $whole * 100 + (int) str_pad(substr($fraction, 0, 2), 2, '0');
    }
}
