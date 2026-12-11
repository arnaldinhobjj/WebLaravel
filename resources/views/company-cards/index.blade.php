@extends('layouts.app')

@section('title', 'Company cards')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Company cards</h2>
            <p class="page-sub">
                @if ($manages)
                    Add each card’s statement lines. The holder says what each payment was for and adds the receipt, then you approve it or ask about it.
                @else
                    Payments on the company cards you hold. Say what each was for and add the receipt; finance then approve it.
                @endif
            </p>
        </div>
    </div>

    @if ($cards->isEmpty() && ! $manages)
        <div class="empty-state"><p><strong>You don’t hold a company card.</strong></p></div>
    @else
        <div class="fire-status">
            <div @class(['card', 'stat-card', 'is-bad' => $overdue > 0])>
                <span class="muted">To explain</span>
                <strong>{{ $toExplain }}@if ($overdue > 0) · {{ $overdue }} over {{ \App\Models\CardTransaction::EXPLAIN_DAYS }} days @endif</strong>
            </div>
            <div class="card stat-card">
                <span class="muted">To approve</span>
                <strong>{{ $toApprove }}</strong>
            </div>
            <div class="card stat-card">
                <span class="muted">Spent this month</span>
                <strong>{{ \App\Models\PurchaseOrder::money($spentThisMonthCents) }}</strong>
            </div>
        </div>

        <div @class(['ticket-layout' => $manages])>
            <div>
                <nav class="tabs" aria-label="Card payments">
                    @foreach (\App\Models\CardTransaction::TABS as $key => $label)
                        <a href="{{ route('company-cards.index', array_filter(['tab' => $key, 'card' => $cardId])) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
                    @endforeach
                </nav>

                @if ($manages && $cards->isNotEmpty())
                    <form method="GET" action="{{ route('company-cards.index') }}" class="filters" data-auto-submit>
                        <input type="hidden" name="tab" value="{{ $tab }}">
                        <label class="field">
                            <span>Card</span>
                            <select name="card">
                                <option value="">Every card</option>
                                @foreach ($cards as $card)
                                    <option value="{{ $card->id }}" @selected($cardId === $card->id)>{{ $card->label() }} · {{ $card->holder?->name }}</option>
                                @endforeach
                            </select>
                        </label>
                    </form>
                @endif

                @if ($lines->isEmpty())
                    <div class="empty-state"><p><strong>{{ match ($tab) { 'unexplained' => 'Nothing to explain.', 'explained' => 'Nothing waiting for approval.', default => 'No payments here.' } }}</strong></p></div>
                @else
                    <div class="card table-scroll">
                        <table class="access-table">
                            <thead><tr><th>Date</th><th>Paid to</th><th>Amount</th>@if ($manages)<th>Card</th>@endif<th>For</th><th>Status</th></tr></thead>
                            <tbody>
                                @foreach ($lines as $line)
                                    <tr>
                                        <td class="nowrap"><a href="{{ route('company-cards.lines.show', $line) }}">{{ $line->spent_on->format('j M Y') }}</a></td>
                                        <td>{{ $line->merchant }}</td>
                                        <td class="nowrap">{{ $line->amount() }}</td>
                                        @if ($manages)<td class="nowrap">{{ $line->card->label() }}<div class="muted small">{{ $line->card->holder?->name }}</div></td>@endif
                                        <td class="wide-cell">{{ $line->purpose ?? '—' }}@if ($line->category) <div class="muted small">{{ \App\Models\CardTransaction::categories()[$line->category] ?? $line->category }}</div> @endif</td>
                                        <td>
                                            <span @class(['pill', 'status-waiting' => $line->status === 'explained', 'pill-pass' => $line->status === 'approved', 'pill-fail' => $line->status === 'queried'])>{{ \App\Models\CardTransaction::STATUSES[$line->status] }}</span>
                                            @if ($line->isOverdue()) <div class="due-badge is-overdue">overdue</div> @endif
                                            @if (($receiptCounts[$line->id] ?? 0) === 0 && $line->amount_cents >= \App\Models\ExpenseClaim::RECEIPT_NEEDED_FROM_CENTS) <div class="muted small">No receipt</div> @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    {{ $lines->links() }}
                @endif

                @if ($cards->isNotEmpty())
                    <h3 class="sub-title">{{ $manages ? 'Cards' : 'Your cards' }}</h3>
                    <div class="card table-scroll">
                        <table class="access-table">
                            <thead><tr><th>Card</th><th>Holder</th><th>This month</th>@if ($manages)<th></th>@endif</tr></thead>
                            <tbody>
                                @foreach ($cards as $card)
                                    @php($month = $monthByCard[$card->id] ?? 0)
                                    <tr>
                                        <td>{{ $card->label() }}@unless ($card->is_active) <span class="pill status-closed">Cancelled</span>@endunless</td>
                                        <td>{{ $card->holder?->name }}</td>
                                        <td class="nowrap">
                                            {{ \App\Models\PurchaseOrder::money($month) }}@if ($card->monthly_limit_cents) of {{ \App\Models\PurchaseOrder::money($card->monthly_limit_cents) }}@endif
                                            @if ($card->monthly_limit_cents && $month > $card->monthly_limit_cents) <div class="due-badge is-overdue">over the limit</div> @endif
                                        </td>
                                        @if ($manages)
                                            <td>
                                                <form method="POST" action="{{ route('company-cards.toggle', $card) }}" class="inline-form">
                                                    @csrf
                                                    <button type="submit" class="link-btn small">{{ $card->is_active ? 'Mark cancelled' : 'Back in use' }}</button>
                                                </form>
                                            </td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            @if ($manages)
                <aside class="ticket-sidebar">
                    @if ($cards->where('is_active', true)->isNotEmpty())
                        <form method="POST" action="{{ route('company-cards.lines.store') }}" class="card">
                            @csrf
                            <h3 class="sub-title">Add statement lines</h3>
                            <label class="field">
                                <span>Card</span>
                                <select name="company_card_id" required @error('company_card_id', 'lines') aria-invalid="true" @enderror>
                                    @foreach ($cards->where('is_active', true) as $card)
                                        <option value="{{ $card->id }}" @selected((string) old('company_card_id', $cardId) === (string) $card->id)>{{ $card->label() }} · {{ $card->holder?->name }}</option>
                                    @endforeach
                                </select>
                                @error('company_card_id', 'lines') <p class="field-error">{{ $message }}</p> @enderror
                            </label>
                            <label class="field">
                                <span>One payment per line: date, paid to, amount <small class="muted">(refunds negative)</small></span>
                                <textarea name="statement" rows="6" required placeholder="03/12/2026, Screwfix Bath, 45.99" @error('statement', 'lines') aria-invalid="true" @enderror>{{ old('statement') }}</textarea>
                                @foreach ($errors->lines->get('statement') as $message) <p class="field-error">{{ $message }}</p> @endforeach
                            </label>
                            <button type="submit" class="btn btn-primary">Add lines</button>
                        </form>
                    @endif
                    <details class="card" @if ($errors->card->any()) open @endif>
                        <summary>Add a card</summary>
                        <form method="POST" action="{{ route('company-cards.store') }}">
                            @csrf
                            <label class="field">
                                <span>Holder</span>
                                <select name="holder_id" required @error('holder_id', 'card') aria-invalid="true" @enderror>
                                    <option value="">Choose…</option>
                                    @foreach ($people as $person)
                                        <option value="{{ $person->id }}" @selected((string) old('holder_id') === (string) $person->id)>{{ $person->name }}</option>
                                    @endforeach
                                </select>
                                @error('holder_id', 'card') <p class="field-error">{{ $message }}</p> @enderror
                            </label>
                            <div class="field-row field-row-2">
                                <label class="field">
                                    <span>Card</span>
                                    <input type="text" name="name" required maxlength="60" placeholder="Visa" value="{{ old('name') }}" @error('name', 'card') aria-invalid="true" @enderror>
                                    @error('name', 'card') <p class="field-error">{{ $message }}</p> @enderror
                                </label>
                                <label class="field">
                                    <span>Last four digits</span>
                                    <input type="text" name="last_four" required inputmode="numeric" maxlength="4" value="{{ old('last_four') }}" @error('last_four', 'card') aria-invalid="true" @enderror>
                                    @error('last_four', 'card') <p class="field-error">{{ $message }}</p> @enderror
                                </label>
                            </div>
                            <label class="field">
                                <span>Monthly limit, £ <small class="muted">(optional)</small></span>
                                <input type="text" name="monthly_limit" inputmode="decimal" value="{{ old('monthly_limit') }}" @error('monthly_limit', 'card') aria-invalid="true" @enderror>
                                @error('monthly_limit', 'card') <p class="field-error">{{ $message }}</p> @enderror
                            </label>
                            <button type="submit" class="btn">Add card</button>
                        </form>
                    </details>
                </aside>
            @endif
        </div>
    @endif
@endsection
