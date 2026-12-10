<?php

namespace App\Http\Controllers;

use App\Models\ExpenseClaim;
use App\Models\MileageJourney;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Notifications\DueDateReminder;
use App\Services\Approvals;
use App\Services\Files\FileStore;
use App\Support\Attachables;
use App\Support\Csv;
use App\Support\CurrentUser;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Expenses: people claim money back with a receipt, someone else approves
 * it in the Approvals inbox, and approvers see monthly totals per person.
 */
class ExpenseController extends Controller
{
    public function index(): View
    {
        $me = CurrentUser::get();
        $claims = ExpenseClaim::where('user_id', $me->id)->with('decidedBy')->latest('spent_on')->latest('id')->paginate(30);

        return view('expenses.index', [
            'claims' => $claims,
            'receiptCounts' => ExpenseClaim::receiptCounts($claims->items()),
            'waiting' => $me->hasPermission('expenses.approve') ? Approvals::expenses($me)?->count() : null,
        ]);
    }

    public function store(Request $request, FileStore $files): RedirectResponse
    {
        $me = CurrentUser::get();
        $data = $request->validate([
            'spent_on' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.today()->subDays(ExpenseClaim::CLAIM_WITHIN_DAYS)->toDateString()],
            'category' => ['required', Rule::in(array_keys(ExpenseClaim::CATEGORIES)), Rule::notIn(['mileage'])],
            'amount' => ['required', 'decimal:0,2', 'min:0.01', 'max:'.(ExpenseClaim::MAX_CENTS / 100)],
            'merchant' => ['nullable', 'string', 'max:120'],
            'description' => ['required', 'string', 'max:200'],
            'receipt' => ['nullable', 'file'],
        ], [
            'spent_on.before_or_equal' => 'Claim expenses once you have spent the money.',
            'spent_on.after_or_equal' => 'Expenses have to be claimed within '.ExpenseClaim::CLAIM_WITHIN_DAYS.' days.',
            'category.not_in' => 'Claim mileage on the Mileage page, which works out the rate from the miles.',
            'amount.decimal' => 'Enter the amount in pounds and pence, such as 12.50.',
            'description.required' => 'Say what it was for.',
            'receipt.uploaded' => 'The receipt couldn’t be uploaded; it may be larger than the server allows.',
        ]);

        $receipt = $request->file('receipt');
        if ($receipt !== null) {
            $files->assertAcceptable($receipt);
        }

        $claim = DB::connection(config('fortvale.connections.people'))->transaction(function () use ($data, $me, $receipt, $files): ExpenseClaim {
            $claim = ExpenseClaim::create([
                'user_id' => $me->id, 'status' => 'pending',
                'spent_on' => $data['spent_on'], 'category' => $data['category'],
                'amount_cents' => (int) round((float) $data['amount'] * 100),
                'merchant' => $data['merchant'] ?? null, 'description' => $data['description'],
            ]);
            if ($receipt !== null) {
                $files->attach($me, 'expense', (string) $claim->id, $receipt);
            }

            return $claim;
        });

        $note = $claim->isMissingReceipt() ? ' Add the receipt before it can be approved.' : ' It now waits for approval.';

        return redirect()->route('expenses.show', $claim)->with('status', "Claimed {$claim->amount()} for {$claim->spent_on->format('D j M')}.{$note}");
    }

    public function show(ExpenseClaim $claim): View
    {
        abort_unless($claim->isVisibleTo(CurrentUser::get()), 404);

        return view('expenses.show', ['claim' => $claim->load(['user', 'decidedBy', 'mileageJourney']), 'receipts' => Attachables::filesFor('expense', $claim->id)]);
    }

    public function cancel(ExpenseClaim $claim): RedirectResponse
    {
        abort_unless($claim->canBeCancelledBy(CurrentUser::get()), 403);
        $cancelled = DB::connection($claim->getConnectionName())->transaction(function () use ($claim): bool {
            $this->lockMileageClaimant($claim);
            if (ExpenseClaim::whereKey($claim->id)->where('status', 'pending')->update(['status' => 'cancelled', 'updated_at' => now()]) === 0) {
                return false;
            }
            $this->repriceMileageAfter($claim);

            return true;
        });
        if (! $cancelled) {
            return back()->withErrors(['status' => 'This claim has already been decided, so it can’t be cancelled.']);
        }

        return back()->with('status', "Cancelled your claim for {$claim->amount()}.");
    }

    public function decide(Request $request, ExpenseClaim $claim): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($claim->canBeDecidedBy($me), 403);
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'decision_note' => ['nullable', 'required_if:decision,reject', 'string', 'max:200'],
        ], ['decision_note.required_if' => 'Say why it was rejected.']);

        $decided = DB::connection($claim->getConnectionName())->transaction(function () use ($claim, $data, $me): bool {
            $this->lockMileageClaimant($claim);
            $locked = ExpenseClaim::whereKey($claim->id)->lockForUpdate()->first();
            if ($locked?->status !== 'pending') {
                return false;
            }
            if ($data['decision'] === 'approve' && $locked->isMissingReceipt()) {
                throw ValidationException::withMessages(['decision' => 'Claims of '.PurchaseOrder::money(ExpenseClaim::RECEIPT_NEEDED_FROM_CENTS).' or more need a receipt before they can be approved.']);
            }

            $locked->update([
                'status' => $data['decision'] === 'approve' ? 'approved' : 'rejected',
                'decided_by_id' => $me->id, 'decided_at' => now(), 'decision_note' => $data['decision_note'] ?? null,
            ]);
            if ($locked->status === 'rejected') {
                $this->repriceMileageAfter($locked);
            }

            return true;
        });
        if (! $decided) {
            return back()->withErrors(['decision' => 'Someone else has already decided this claim.']);
        }
        $claim->refresh();
        $claim->user->notify(new DueDateReminder(
            ($claim->status === 'approved' ? 'Expense approved: ' : 'Expense rejected: ')."{$claim->amount()} on {$claim->spent_on->format('j M')}",
            collect([$me->name, $claim->decision_note])->filter()->implode(' · '),
            route('expenses.show', $claim, false),
        ));

        return back()->with('status', ($claim->status === 'approved' ? 'Approved' : 'Rejected')." {$claim->user->name}’s {$claim->amount()} for {$claim->description}.");
    }

    /**
     * Mileage claims change status under the claimant lock that pricing and
     * re-pricing hold, so a decision or cancellation can't land part-way
     * through sharing out the full-rate miles.
     */
    private function lockMileageClaimant(ExpenseClaim $claim): void
    {
        if ($claim->category === 'mileage') {
            MileageJourney::lockClaimant($claim->user_id);
        }
    }

    /**
     * A mileage claim that stops counting frees its full-rate miles for the
     * claimant's later journeys still waiting.
     */
    private function repriceMileageAfter(ExpenseClaim $claim): void
    {
        if ($claim->category === 'mileage') {
            MileageJourney::repriceWaiting($claim->user_id, $claim->spent_on);
        }
    }

    /**
     * Approved expenses per person for a month.
     */
    public function totals(Request $request): View
    {
        $month = $this->month($request);

        return view('expenses.totals', ['month' => $month, 'rows' => $this->monthlyRows($month)]);
    }

    public function exportTotals(Request $request): StreamedResponse
    {
        $month = $this->month($request);
        $claims = ExpenseClaim::where('status', 'approved')
            ->where('spent_on', '>=', $month->toDateString())->where('spent_on', '<', $month->addMonth()->toDateString())
            ->with(['user:id,name,email', 'decidedBy:id,name'])->orderBy('spent_on')->orderBy('id')->get();

        return response()->streamDownload(function () use ($claims) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Date', 'Name', 'Email', 'Category', 'Merchant', 'Description', 'Amount', 'Approved by'], escape: '');
            foreach ($claims as $claim) {
                fputcsv($out, array_map(Csv::safe(...), [
                    $claim->spent_on->toDateString(), $claim->user->name, $claim->user->email, $claim->categoryLabel(),
                    (string) $claim->merchant, $claim->description, number_format($claim->amount_cents / 100, 2, '.', ''), (string) $claim->decidedBy?->name,
                ]), escape: '');
            }
            fclose($out);
        }, 'expenses-'.$month->format('Y-m').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return Collection<int, array{user: User, claims: int, byCategory: array<string, int>, cents: int}>
     */
    private function monthlyRows(CarbonImmutable $month): Collection
    {
        return ExpenseClaim::where('status', 'approved')
            ->where('spent_on', '>=', $month->toDateString())->where('spent_on', '<', $month->addMonth()->toDateString())
            ->with('user:id,name,email')->get()
            ->groupBy('user_id')
            ->map(fn (Collection $claims): array => [
                'user' => $claims->first()->user,
                'claims' => $claims->count(),
                'byCategory' => $claims->groupBy('category')->map(fn (Collection $group): int => (int) $group->sum('amount_cents'))->all(),
                'cents' => (int) $claims->sum('amount_cents'),
            ])
            ->sortBy(fn (array $row): string => $row['user']->name)->values();
    }

    /**
     * The first of the month asked for (?month=2026-11), this month otherwise.
     */
    private function month(Request $request): CarbonImmutable
    {
        $asked = (string) $request->query('month');
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $asked) ? CarbonImmutable::createFromFormat('!Y-m', $asked) : today()->toImmutable();

        return $month->startOfMonth()->gt(today()) ? today()->toImmutable()->startOfMonth() : $month->startOfMonth();
    }
}
