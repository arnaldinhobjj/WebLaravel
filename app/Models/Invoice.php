<?php

namespace App\Models;

use Database\Factories\InvoiceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A supplier's invoice, usually for a purchase order. It is checked against
 * the order, approved for payment by someone other than whoever logged it,
 * then paid; or disputed until the supplier sorts it out.
 */
#[Fillable(['supplier_id', 'purchase_order_id', 'number', 'issued_on', 'due_on', 'amount_cents', 'status', 'logged_by_id', 'approved_by_id', 'approved_at', 'paid_on', 'payment_reference', 'dispute_reason', 'notes'])]
class Invoice extends Model
{
    /** @use HasFactory<InvoiceFactory> */
    use HasFactory;

    public const STATUSES = ['received' => 'To approve', 'approved' => 'Approved to pay', 'disputed' => 'Disputed', 'paid' => 'Paid'];

    public const TABS = ['approve' => 'To approve', 'pay' => 'To pay', 'overdue' => 'Overdue', 'disputed' => 'Disputed', 'paid' => 'Paid', 'all' => 'All'];

    /**
     * Each way an invoice can move: from which statuses and to which.
     *
     * @var array<string, array{from: list<string>, to: string}>
     */
    public const MOVES = [
        'approve' => ['from' => ['received'], 'to' => 'approved'],
        'dispute' => ['from' => ['received', 'approved'], 'to' => 'disputed'],
        'resolve' => ['from' => ['disputed'], 'to' => 'received'],
        'pay' => ['from' => ['approved'], 'to' => 'paid'],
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
            'amount_cents' => 'integer',
            'logged_by_id' => 'integer',
            'approved_by_id' => 'integer',
            'issued_on' => 'date',
            'due_on' => 'date',
            'paid_on' => 'date',
            'approved_at' => 'datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function loggedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'logged_by_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_id');
    }

    /**
     * @param  Builder<Invoice>  $query
     */
    public function scopeUnpaid(Builder $query): void
    {
        $query->where('status', '!=', 'paid');
    }

    /**
     * @param  Builder<Invoice>  $query
     */
    public function scopeInTab(Builder $query, string $tab): void
    {
        match ($tab) {
            'approve' => $query->where('status', 'received'),
            'pay' => $query->where('status', 'approved'),
            'overdue' => $query->unpaid()->whereDate('due_on', '<', today()),
            'disputed' => $query->where('status', 'disputed'),
            'paid' => $query->where('status', 'paid'),
            default => null,
        };
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst($this->status);
    }

    public function isOverdue(): bool
    {
        return $this->status !== 'paid' && $this->due_on->lt(today());
    }

    /**
     * How much more (or, below zero, less) the invoice asks than its order's
     * total; null without an order.
     */
    public function differenceFromOrderCents(): ?int
    {
        return $this->purchaseOrder === null ? null : $this->amount_cents - $this->purchaseOrder->total_cents;
    }

    /**
     * What to check before approving: a different amount than the order, an
     * order that hasn't arrived, or one that is already invoiced elsewhere.
     *
     * @return list<string>
     */
    public function matchProblems(): array
    {
        $order = $this->purchaseOrder;
        if ($order === null) {
            return ['Not matched to a purchase order.'];
        }

        $problems = [];
        $difference = $this->differenceFromOrderCents();
        if ($difference !== 0) {
            $problems[] = ($difference > 0 ? PurchaseOrder::money($difference).' more' : PurchaseOrder::money(-$difference).' less').' than purchase order #'.$order->id.' ('.PurchaseOrder::money($order->total_cents).').';
        }
        if ($order->status !== 'received') {
            $problems[] = "Purchase order #{$order->id} is {$order->statusLabel()}, not received yet.";
        }
        $others = $order->invoices()->whereKeyNot($this->id)->count();
        if ($others > 0) {
            $problems[] = "Purchase order #{$order->id} already has {$others} other ".str('invoice')->plural($others).'.';
        }

        return $problems;
    }

    /**
     * Approvers decide on invoices other people logged; the rest is for
     * whoever may edit invoices.
     */
    public function allows(string $move, User $person): bool
    {
        if (! in_array($this->status, self::MOVES[$move]['from'] ?? [], true)) {
            return false;
        }

        return match ($move) {
            'approve' => $person->hasPermission('invoices.approve') && $this->logged_by_id !== $person->id,
            'dispute' => $person->hasPermission('invoices.edit') || $person->hasPermission('invoices.approve'),
            default => $person->hasPermission('invoices.edit'),
        };
    }
}
