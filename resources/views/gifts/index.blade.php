@extends('layouts.app')

@section('title', 'Gifts and hospitality')

@php($money = fn (int $cents): string => \App\Models\PurchaseOrder::money($cents))

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Gifts and hospitality</h2>
            <p class="page-sub">Declare anything you’re offered or give at work: gifts, meals, tickets, trips. Under {{ $money(\App\Models\Gift::APPROVAL_FROM_CENTS) }} it’s just noted; from {{ $money(\App\Models\Gift::APPROVAL_FROM_CENTS) }} a manager approves or declines it, and a declined gift goes back.</p>
        </div>
    </div>

    <div class="fire-status">
        <div @class(['card', 'stat-card', 'is-bad' => $manages && $waiting > 0])>
            <span class="muted">{{ $manages ? 'To decide' : 'Yours waiting' }}</span>
            <strong>{{ $waiting }}</strong>
        </div>
        <div class="card stat-card">
            <span class="muted">{{ $manages ? 'Declared' : 'Yours' }} this year</span>
            <strong>{{ $yearCount }}@if ($yearCents > 0) · {{ $money($yearCents) }}@endif</strong>
        </div>
        <div @class(['card', 'stat-card', 'is-bad' => $notGivenBack > 0])>
            <span class="muted">Declined, not given back</span>
            <strong>{{ $notGivenBack }}</strong>
        </div>
    </div>

    @php($declares = auth()->user()->can('gifts.create'))
    <div @class(['ticket-layout' => $declares])>
        <div>
            @if (count($tabs) > 1)
                <nav class="tabs" aria-label="Gifts">
                    @foreach ($tabs as $key => $label)
                        <a href="{{ route('gifts.index', ['tab' => $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
                    @endforeach
                </nav>
            @endif

            @if ($gifts->isEmpty())
                <div class="empty-state"><p><strong>{{ $tab === 'waiting' ? 'Nothing to decide.' : 'Nothing declared here.' }}</strong></p></div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>When</th><th>What</th><th>Who</th><th class="num">Worth</th><th>Status</th></tr></thead>
                        <tbody>
                            @foreach ($gifts as $gift)
                                <tr>
                                    <td class="nowrap">{{ $gift->occurred_on->format('j M Y') }}</td>
                                    <td class="wide-cell"><a href="{{ route('gifts.show', $gift) }}">{{ $gift->title() }}</a><div class="muted small">{{ \Illuminate\Support\Str::limit($gift->description, 90) }}</div></td>
                                    <td>{{ $gift->user?->name ?? '—' }}<div class="muted small">{{ $gift->directionLabel() }}</div></td>
                                    <td class="num nowrap">{{ $money($gift->value_cents) }}</td>
                                    <td>
                                        <span @class(['pill', 'status-waiting' => $gift->isPending(), 'pill-pass' => $gift->status === 'approved', 'pill-fail' => $gift->status === 'declined', 'status-closed' => in_array($gift->status, ['noted', 'withdrawn'], true)])>{{ $gift->statusLabel() }}</span>
                                        @if ($gift->mustBeGivenBack()) <div @class(['due-badge', 'is-overdue' => $gift->isGiveBackOverdue()])>to give back</div> @endif
                                        @if ($gift->given_back_on) <div class="muted small">Given back {{ $gift->given_back_on->format('j M') }}</div> @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                {{ $gifts->links() }}
            @endif
        </div>

        @if ($declares)
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('gifts.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Declare something</h3>
                    <div class="field-row field-row-2">
                        <label class="field">
                            <span>Which way</span>
                            <select name="direction" required>
                                @foreach (\App\Models\Gift::DIRECTIONS as $key => $label)
                                    <option value="{{ $key }}" @selected(old('direction', 'received') === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="field">
                            <span>What kind</span>
                            <select name="kind" required>
                                @foreach (\App\Models\Gift::KINDS as $key => $label)
                                    <option value="{{ $key }}" @selected(old('kind', 'gift') === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                    </div>
                    <label class="field">
                        <span>From or for whom</span>
                        <input type="text" name="counterparty" required maxlength="150" placeholder="Company and person" value="{{ old('counterparty') }}" @error('counterparty') aria-invalid="true" @enderror>
                        @error('counterparty') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    @if ($suppliers->isNotEmpty())
                        <label class="field">
                            <span>Supplier <small class="muted">(if they are one)</small></span>
                            <select name="supplier_id" @error('supplier_id') aria-invalid="true" @enderror>
                                <option value="">—</option>
                                @foreach ($suppliers as $supplier)
                                    <option value="{{ $supplier->id }}" @selected((string) old('supplier_id') === (string) $supplier->id)>{{ $supplier->name }}</option>
                                @endforeach
                            </select>
                            @error('supplier_id') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                    @endif
                    <label class="field">
                        <span>What it is</span>
                        <input type="text" name="description" required maxlength="300" placeholder="e.g. Two tickets to the cup final" value="{{ old('description') }}" @error('description') aria-invalid="true" @enderror>
                        @error('description') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <div class="field-row field-row-2">
                        <label class="field">
                            <span>Rough value, £</span>
                            <input type="text" name="value" required inputmode="decimal" value="{{ old('value') }}" @error('value') aria-invalid="true" @enderror>
                            @error('value') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>When</span>
                            <input type="date" name="occurred_on" required value="{{ old('occurred_on', today()->toDateString()) }}" @error('occurred_on') aria-invalid="true" @enderror>
                            @error('occurred_on') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                    </div>
                    <label class="field">
                        <span>Business reason <small class="muted">(optional)</small></span>
                        <textarea name="reason" rows="2" maxlength="500" @error('reason') aria-invalid="true" @enderror>{{ old('reason') }}</textarea>
                        @error('reason') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <button type="submit" class="btn btn-primary">Declare it</button>
                </form>
            </aside>
        @endif
    </div>
@endsection
