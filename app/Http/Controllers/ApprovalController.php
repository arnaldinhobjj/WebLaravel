<?php

namespace App\Http\Controllers;

use App\Models\Budget;
use App\Models\ExpenseClaim;
use App\Models\PurchaseOrder;
use App\Services\Approvals;
use App\Support\CurrentUser;
use Illuminate\View\View;

/**
 * One inbox for everything waiting for my decision, oldest first.
 */
class ApprovalController extends Controller
{
    public const LIMIT = 100;

    public function index(): View
    {
        $me = CurrentUser::get();
        $orders = Approvals::purchaseOrders($me)?->with(['supplier', 'requester'])->orderBy('submitted_at')->orderBy('id')->limit(self::LIMIT)->get();
        $expenses = Approvals::expenses($me)?->with('user')->orderBy('spent_on')->orderBy('id')->limit(self::LIMIT)->get();
        $invoices = Approvals::invoices($me)?->with(['supplier', 'purchaseOrder', 'loggedBy'])->orderBy('due_on')->orderBy('id')->limit(self::LIMIT)->get();

        return view('approvals.index', [
            'orders' => $orders,
            'budgetChecks' => $orders?->mapWithKeys(fn (PurchaseOrder $order): array => [$order->id => Budget::checkFor($order)]),
            'invoices' => $invoices,
            'leave' => Approvals::leave($me)?->with('user')->orderBy('starts_on')->orderBy('id')->limit(self::LIMIT)->get(),
            'permits' => Approvals::permits($me)?->with(['requester', 'building'])->orderBy('starts_at')->orderBy('id')->limit(self::LIMIT)->get(),
            'overtime' => Approvals::overtime($me)?->with('user')->orderBy('worked_on')->orderBy('id')->limit(self::LIMIT)->get(),
            'expenses' => $expenses,
            'receiptCounts' => ExpenseClaim::receiptCounts($expenses ?? []),
            'timesheets' => Approvals::timesheets($me)?->with(['user', 'entries'])->orderBy('week_starts_on')->orderBy('id')->limit(self::LIMIT)->get(),
            'trainingRequests' => Approvals::trainingRequests($me)?->with(['user', 'course'])->orderBy('created_at')->orderBy('id')->limit(self::LIMIT)->get(),
            'shiftSwaps' => Approvals::shiftSwaps($me)?->with(['shift', 'from', 'takenBy'])->orderBy('updated_at')->orderBy('id')->limit(self::LIMIT)->get(),
            'purchaseRequests' => Approvals::purchaseRequests($me)?->with('requestedBy')->orderBy('created_at')->orderBy('id')->limit(self::LIMIT)->get(),
            'cardLines' => Approvals::cardLines($me)?->with('card.holder')->orderBy('spent_on')->orderBy('id')->limit(self::LIMIT)->get(),
            'covering' => $me->coveringFor(),
            'gifts' => Approvals::gifts($me)?->with('user')->orderBy('occurred_on')->orderBy('id')->limit(self::LIMIT)->get(),
        ]);
    }
}
