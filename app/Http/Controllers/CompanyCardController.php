<?php

namespace App\Http\Controllers;

use App\Models\CardTransaction;
use App\Models\CompanyCard;
use App\Models\ExpenseClaim;
use App\Models\PurchaseOrder;
use App\Models\StoredFile;
use App\Models\User;
use App\Notifications\DueDateReminder;
use App\Support\Attachables;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Company cards: finance add the cards and their statement lines, each
 * holder says what their lines were for and attaches the receipts, and
 * finance approve or query them.
 */
class CompanyCardController extends Controller
{
    public function index(Request $request): View
    {
        $me = CurrentUser::get();
        $manages = $me->hasPermission('card_transactions.manage');
        $tab = array_key_exists((string) $request->query('tab'), CardTransaction::TABS) ? (string) $request->query('tab') : ($manages ? 'explained' : 'unexplained');
        $cards = CompanyCard::with('holder')->when(! $manages, fn ($query) => $query->where('holder_id', $me->id))->orderByDesc('is_active')->orderBy('name')->get();
        $cardId = $manages && $cards->contains('id', (int) $request->query('card')) ? (int) $request->query('card') : null;

        $visible = CardTransaction::visibleTo($me);
        $open = $visible->clone()->whereIn('status', ['unexplained', 'queried', 'explained'])->get();
        $lines = $visible->clone()->with('card.holder')->when($cardId !== null, fn ($query) => $query->where('company_card_id', $cardId))
            ->when($tab !== 'all', fn ($query) => $query->where('status', $tab))->orderByDesc('spent_on')->orderByDesc('id')->paginate(50)->withQueryString();

        return view('company-cards.index', [
            'tab' => $tab,
            'manages' => $manages,
            'cards' => $cards,
            'cardId' => $cardId,
            'lines' => $lines,
            'receiptCounts' => $this->receiptCounts($lines->getCollection()->pluck('id')->all()),
            'toExplain' => $open->whereIn('status', ['unexplained', 'queried'])->count(),
            'toApprove' => $open->where('status', 'explained')->count(),
            'overdue' => $open->filter->isOverdue()->count(),
            'spentThisMonthCents' => (int) $visible->clone()->whereDate('spent_on', '>=', today()->startOfMonth())->sum('amount_cents'),
            'monthByCard' => CardTransaction::whereDate('spent_on', '>=', today()->startOfMonth())->whereIn('company_card_id', $cards->pluck('id'))
                ->groupBy('company_card_id')->selectRaw('company_card_id, sum(amount_cents) as total')->pluck('total', 'company_card_id')->map(fn ($total): int => (int) $total),
            'people' => $manages ? User::orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }

    public function storeCard(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('card', [
            'holder_id' => ['required', 'integer', Rule::exists(User::class, 'id')],
            'name' => ['required', 'string', 'max:60'],
            'last_four' => ['required', 'digits:4'],
            'monthly_limit' => ['nullable', 'regex:'.PurchaseOrder::PRICE_PATTERN],
        ], [
            'last_four.digits' => 'Give the last four digits on the card.',
            'monthly_limit.regex' => 'Give the limit in pounds, e.g. 1,500.',
        ]);

        $card = CompanyCard::create([
            'holder_id' => (int) $data['holder_id'],
            'name' => trim($data['name']),
            'last_four' => $data['last_four'],
            'monthly_limit_cents' => filled($data['monthly_limit'] ?? null) ? PurchaseOrder::parseCents($data['monthly_limit']) : null,
        ]);

        return redirect()->route('company-cards.index', ['tab' => 'all', 'card' => $card->id])->with('status', "Added {$card->label()} for {$card->holder->name}.");
    }

    public function toggleCard(CompanyCard $card): RedirectResponse
    {
        $card->update(['is_active' => ! $card->is_active]);

        return back()->with('status', $card->is_active ? "{$card->label()} is in use again." : "{$card->label()} is marked as cancelled. Its lines stay.");
    }

    /**
     * Adds statement lines pasted one per line, skipping any already added,
     * and tells the holder there are lines to explain.
     */
    public function storeLines(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('lines', [
            'company_card_id' => ['required', 'integer', Rule::exists(CompanyCard::class, 'id')],
            'statement' => ['required', 'string', 'max:20000'],
        ], ['statement.required' => 'Paste the statement lines, one per line.']);

        $parsed = CardTransaction::parseStatement($data['statement']);
        if ($parsed['errors'] !== []) {
            throw ValidationException::withMessages(['statement' => array_slice($parsed['errors'], 0, 5)])->errorBag('lines');
        }
        if (count($parsed['lines']) > 200) {
            throw ValidationException::withMessages(['statement' => 'Add up to 200 lines at a time.'])->errorBag('lines');
        }

        $card = CompanyCard::with('holder')->findOrFail($data['company_card_id']);
        $me = CurrentUser::get();
        [$added, $skipped] = DB::connection($card->getConnectionName())->transaction(function () use ($card, $parsed, $me): array {
            CompanyCard::whereKey($card->id)->lockForUpdate()->first();
            $added = 0;
            $skipped = 0;
            // Two identical lines on a statement are two payments, so the
            // n-th copy of a line is only skipped if n copies are already in.
            $seen = [];
            foreach ($parsed['lines'] as $line) {
                $key = $line['spent_on'].'|'.$line['merchant'].'|'.$line['amount_cents'];
                $seen[$key] = ($seen[$key] ?? 0) + 1;
                $already = CardTransaction::where('company_card_id', $card->id)->whereDate('spent_on', $line['spent_on'])
                    ->where('merchant', $line['merchant'])->where('amount_cents', $line['amount_cents'])->count();
                if ($already >= $seen[$key]) {
                    $skipped++;

                    continue;
                }
                CardTransaction::create([...$line, 'company_card_id' => $card->id, 'status' => 'unexplained', 'added_by_id' => $me->id]);
                $added++;
            }

            return [$added, $skipped];
        });

        if ($added > 0 && $card->holder_id !== $me->id) {
            $card->holder->notify(new DueDateReminder(
                "{$added} card ".str('payment')->plural($added).' to explain',
                "On your {$card->label()}. Say what each was for and add the receipt.",
                route('company-cards.index', ['tab' => 'unexplained'], false),
            ));
        }

        return redirect()->route('company-cards.index', ['tab' => 'unexplained', 'card' => $card->id])
            ->with('status', "Added {$added} ".str('line')->plural($added)." to {$card->label()}.".($skipped > 0 ? " Skipped {$skipped} already there." : ''));
    }

    public function show(CardTransaction $transaction): View
    {
        abort_unless($transaction->isVisibleTo(CurrentUser::get()), 404);

        return view('company-cards.show', [
            'line' => $transaction->load(['card.holder', 'decidedBy']),
            'receipts' => Attachables::filesFor('card_transaction', $transaction->id),
        ]);
    }

    public function explain(Request $request, CardTransaction $transaction): RedirectResponse
    {
        abort_unless($transaction->canBeExplainedBy(CurrentUser::get()), 403);
        $data = $request->validateWithBag('explain', [
            'purpose' => ['required', 'string', 'max:200'],
            'category' => ['required', Rule::in(array_keys(CardTransaction::categories()))],
        ], ['purpose.required' => 'Say what it was for.']);

        $changes = ['purpose' => trim($data['purpose']), 'category' => $data['category'], 'status' => 'explained', 'explained_at' => now()];
        $updated = CardTransaction::whereKey($transaction->id)->where('status', '!=', 'approved')->update([...$changes, 'updated_at' => now()]);
        abort_unless($updated === 1, 409, 'This line has already been approved.');
        $transaction->forceFill($changes)->syncOriginal();

        $missing = $this->isMissingReceipt($transaction) ? ' Add the receipt so it can be approved.' : '';

        return redirect()->route('company-cards.lines.show', $transaction)->with('status', "Explained {$transaction->amount()} at {$transaction->merchant}.{$missing}");
    }

    public function decide(Request $request, CardTransaction $transaction): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_if($transaction->card->holder_id === $me->id, 403, 'Someone else approves your own card.');
        abort_unless($transaction->status === 'explained', 409, 'This line isn’t waiting for approval; reload the page.');
        $data = $request->validateWithBag('decide', [
            'decision' => ['required', Rule::in(['approve', 'query'])],
            'query_note' => ['nullable', 'required_if:decision,query', 'string', 'max:300'],
        ], ['query_note.required_if' => 'Say what you need to know.']);

        DB::connection($transaction->getConnectionName())->transaction(function () use ($request, $transaction, $data, $me): void {
            $locked = CardTransaction::whereKey($transaction->id)->lockForUpdate()->first();
            abort_unless($locked?->status === 'explained', 409, 'This line isn’t waiting for approval; reload the page.');
            // The form sends when the explanation it showed was given, so one rewritten since isn't approved unread.
            abort_unless($locked->explained_at?->format('Y-m-d H:i:s') === $request->input('explained_at'), 409, 'This line has been explained again since you opened it; reload the page.');
            if ($data['decision'] === 'approve' && $this->isMissingReceipt($locked)) {
                throw ValidationException::withMessages(['decision' => 'Payments of '.PurchaseOrder::money(ExpenseClaim::RECEIPT_NEEDED_FROM_CENTS).' or more need a receipt before they can be approved.'])->errorBag('decide');
            }
            $locked->update([
                'status' => $data['decision'] === 'approve' ? 'approved' : 'queried',
                'query_note' => $data['decision'] === 'query' ? trim($data['query_note']) : $locked->query_note,
                'decided_by_id' => $me->id,
                'decided_at' => now(),
            ]);
        });
        $transaction->refresh();

        if ($transaction->status === 'queried') {
            $transaction->card->holder->notify(new DueDateReminder(
                "Card payment queried: {$transaction->amount()} at {$transaction->merchant}",
                "{$me->name}: {$transaction->query_note}",
                route('company-cards.lines.show', $transaction, false),
            ));
        }

        return redirect()->route('company-cards.index', ['tab' => 'explained'])
            ->with('status', ($transaction->status === 'approved' ? 'Approved' : 'Queried')." {$transaction->amount()} at {$transaction->merchant}.");
    }

    /**
     * A payment of the expense receipt threshold or more with no receipt.
     */
    private function isMissingReceipt(CardTransaction $transaction): bool
    {
        return $transaction->amount_cents >= ExpenseClaim::RECEIPT_NEEDED_FROM_CENTS
            && ($this->receiptCounts([$transaction->id])[$transaction->id] ?? 0) === 0;
    }

    /**
     * How many receipts each line has.
     *
     * @param  list<int>  $ids
     * @return array<int, int>
     */
    private function receiptCounts(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return StoredFile::where('attachable_type', 'card_transaction')->whereIn('attachable_id', array_map('strval', $ids))
            ->groupBy('attachable_id')->selectRaw('attachable_id, count(*) as files')->pluck('files', 'attachable_id')
            ->mapWithKeys(fn ($files, $id): array => [(int) $id => (int) $files])->all();
    }
}
