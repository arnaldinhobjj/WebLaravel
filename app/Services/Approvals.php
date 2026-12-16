<?php

namespace App\Services;

use App\Models\CardTransaction;
use App\Models\CompanyCard;
use App\Models\ExpenseClaim;
use App\Models\Gift;
use App\Models\Invoice;
use App\Models\LeaveRequest;
use App\Models\OvertimeClaim;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\ShiftSwap;
use App\Models\Timesheet;
use App\Models\TrainingRequest;
use App\Models\User;
use App\Models\WorkPermit;
use Illuminate\Database\Eloquent\Builder;

/**
 * What is waiting for someone's decision: purchase orders they may approve,
 * invoices they may approve for payment, and other people's leave, permits
 * to work, overtime, expenses, timesheets, training requests, shift swaps,
 * purchase requests, company card payments and gifts. Never their own.
 * Managers also decide their own team's timesheets and training requests.
 */
class Approvals
{
    /**
     * Whether the person approves anything at all.
     */
    public static function appliesTo(User $person): bool
    {
        return $person->hasPermission('purchase_orders.approve') || $person->hasPermission('invoices.approve') || $person->hasPermission('leave.approve') || $person->hasPermission('work_permits.approve') || $person->hasPermission('overtime.approve') || $person->hasPermission('expenses.approve')
            || $person->hasPermission('timesheets.approve') || $person->hasPermission('training_requests.manage') || $person->hasPermission('shifts.edit')
            || $person->hasPermission('purchase_requests.manage') || $person->hasPermission('card_transactions.manage') || $person->hasPermission('gifts.manage') || self::managesAnyone($person);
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
     * Submitted timesheets: anyone's for timesheet approvers, otherwise the
     * person's own team's, or null when they decide none.
     *
     * @return Builder<Timesheet>|null
     */
    public static function timesheets(User $person): ?Builder
    {
        return self::forApproverOrManager(Timesheet::where('status', 'submitted'), $person, 'timesheets.approve');
    }

    /**
     * Training requests waiting for a decision: anyone's for training
     * administrators, otherwise the person's own team's, or null when they decide none.
     *
     * @return Builder<TrainingRequest>|null
     */
    public static function trainingRequests(User $person): ?Builder
    {
        return self::forApproverOrManager(TrainingRequest::where('status', 'pending'), $person, 'training_requests.manage');
    }

    /**
     * Shift swaps someone has taken, waiting for a rota planner, that the
     * person is not part of, or null when they don't plan the rota.
     *
     * @return Builder<ShiftSwap>|null
     */
    public static function shiftSwaps(User $person): ?Builder
    {
        if (! $person->hasPermission('shifts.edit')) {
            return null;
        }

        return ShiftSwap::where('status', 'taken')->where('from_user_id', '!=', $person->id)
            ->where(fn (Builder $query) => $query->whereNull('taken_by_id')->orWhere('taken_by_id', '!=', $person->id));
    }

    /**
     * Other people's purchase requests waiting to be ordered or declined, or
     * null when the person doesn't handle them.
     *
     * @return Builder<PurchaseRequest>|null
     */
    public static function purchaseRequests(User $person): ?Builder
    {
        if (! $person->hasPermission('purchase_requests.manage')) {
            return null;
        }

        return PurchaseRequest::where('status', 'pending')->where(fn (Builder $query) => $query->whereNull('requested_by_id')->orWhere('requested_by_id', '!=', $person->id));
    }

    /**
     * Explained company card payments on other people's cards, waiting for
     * approval, or null when the person doesn't approve card payments.
     *
     * @return Builder<CardTransaction>|null
     */
    public static function cardLines(User $person): ?Builder
    {
        if (! $person->hasPermission('card_transactions.manage')) {
            return null;
        }

        return CardTransaction::where('status', 'explained')
            ->whereIn('company_card_id', CompanyCard::where(fn (Builder $query) => $query->whereNull('holder_id')->orWhere('holder_id', '!=', $person->id))->select('id'));
    }

    /**
     * Other people's gifts and hospitality waiting for a decision, or null
     * when the person doesn't decide on them.
     *
     * @return Builder<Gift>|null
     */
    public static function gifts(User $person): ?Builder
    {
        if (! $person->hasPermission('gifts.manage')) {
            return null;
        }

        return Gift::where('status', 'pending')->where(fn (Builder $query) => $query->whereNull('user_id')->orWhere('user_id', '!=', $person->id));
    }

    /**
     * How many things wait for the person, for the sidebar badge.
     */
    public static function count(User $person): int
    {
        return (int) self::purchaseOrders($person)?->count() + (int) self::invoices($person)?->count() + (int) self::leave($person)?->count() + (int) self::permits($person)?->count() + (int) self::overtime($person)?->count() + (int) self::expenses($person)?->count()
            + (int) self::timesheets($person)?->count() + (int) self::trainingRequests($person)?->count() + (int) self::shiftSwaps($person)?->count()
            + (int) self::purchaseRequests($person)?->count() + (int) self::cardLines($person)?->count() + (int) self::gifts($person)?->count();
    }

    private static function managesAnyone(User $person): bool
    {
        return User::whereIn('manager_id', $person->managerIdsCovered())->exists();
    }

    /**
     * Narrows to other people's items, and to the person's own team unless they hold the permission.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>|null
     */
    private static function forApproverOrManager(Builder $query, User $person, string $permission): ?Builder
    {
        if ($person->hasPermission($permission)) {
            return $query->where('user_id', '!=', $person->id);
        }
        if (! self::managesAnyone($person)) {
            return null;
        }

        return $query->where('user_id', '!=', $person->id)->whereIn('user_id', User::whereIn('manager_id', $person->managerIdsCovered())->select('id'));
    }
}
