<?php

namespace App\Services;

use App\Models\ExpenseClaim;
use App\Models\Invoice;
use App\Models\LeaveRequest;
use App\Models\OvertimeClaim;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Models\WorkPermit;
use Illuminate\Database\Eloquent\Builder;

/**
 * What is waiting for someone's decision: purchase orders they may approve,
 * invoices they may approve for payment, and other people's leave, permits
 * to work, overtime and expenses. Never their own.
 */
class Approvals
{
    /**
     * Whether the person approves anything at all.
     */
    public static function appliesTo(User $person): bool
    {
        return $person->hasPermission('purchase_orders.approve') || $person->hasPermission('invoices.approve') || $person->hasPermission('leave.approve') || $person->hasPermission('work_permits.approve') || $person->hasPermission('overtime.approve') || $person->hasPermission('expenses.approve');
    }

    /**
     * Submitted purchase orders the person may approve, or null when they can't approve any.
     *
     * @return Builder<PurchaseOrder>|null
     */
    public static function purchaseOrders(User $person): ?Builder
    {
        if (! $person->hasPermission('purchase_orders.approve')) {
            return null;
        }

        return PurchaseOrder::where('status', 'submitted')
            ->where(fn (Builder $query) => $query->whereNull('requested_by_id')->orWhere('requested_by_id', '!=', $person->id));
    }

    /**
     * Invoices waiting for approval that the person didn't log, or null when they can't approve any.
     *
     * @return Builder<Invoice>|null
     */
    public static function invoices(User $person): ?Builder
    {
        if (! $person->hasPermission('invoices.approve')) {
            return null;
        }

        return Invoice::where('status', 'received')
            ->where(fn (Builder $query) => $query->whereNull('logged_by_id')->orWhere('logged_by_id', '!=', $person->id));
    }

    /**
     * Other people's leave waiting for a decision, or null when the person doesn't approve leave.
     *
     * @return Builder<LeaveRequest>|null
     */
    public static function leave(User $person): ?Builder
    {
        return $person->hasPermission('leave.approve') ? LeaveRequest::awaiting($person) : null;
    }

    /**
     * Other people's permits to work waiting for approval, or null when the person doesn't approve them.
     *
     * @return Builder<WorkPermit>|null
     */
    public static function permits(User $person): ?Builder
    {
        return $person->hasPermission('work_permits.approve') ? WorkPermit::awaiting($person) : null;
    }

    /**
     * Other people's overtime claims waiting for a decision, or null when the person doesn't approve overtime.
     *
     * @return Builder<OvertimeClaim>|null
     */
    public static function overtime(User $person): ?Builder
    {
        return $person->hasPermission('overtime.approve') ? OvertimeClaim::awaiting($person) : null;
    }

    /**
     * Other people's expense claims waiting for a decision, or null when the person doesn't approve expenses.
     *
     * @return Builder<ExpenseClaim>|null
     */
    public static function expenses(User $person): ?Builder
    {
        return $person->hasPermission('expenses.approve') ? ExpenseClaim::awaiting($person) : null;
    }

    /**
     * How many things wait for the person, for the sidebar badge.
     */
    public static function count(User $person): int
    {
        return (int) self::purchaseOrders($person)?->count() + (int) self::invoices($person)?->count() + (int) self::leave($person)?->count() + (int) self::permits($person)?->count() + (int) self::overtime($person)?->count() + (int) self::expenses($person)?->count();
    }
}
