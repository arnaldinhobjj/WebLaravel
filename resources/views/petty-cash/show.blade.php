@extends('layouts.app')

@section('title', $tin->name)

@php $money = fn (int $cents): string => \App\Models\PurchaseOrder::money($cents); @endphp

@section('content')
    <div class="page-head">
        <div>
            <p class="muted small"><a href="{{ route('petty-cash.index') }}">Petty cash</a></p>
            <h2 class="section-title">{{ $tin->name }}</h2>
            <p class="page-sub">Held by {{ $tin->holder?->name ?? 'nobody' }} · float {{ $money($tin->float_cents) }}</p>
        </div>
    </div>

    <div class="fire-status">
        <div @class(['card', 'stat-card', 'is-bad' => $balance < $tin->float_cents / 4])>
            <span class="muted">Should be in the tin</span>
            <strong>{{ $money($balance) }}</strong>
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            @if ($entries->isEmpty())
                <p class="muted">Nothing recorded yet.</p>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Date</th><th>What</th><th class="num">In</th><th class="num">Out</th><th class="num">Balance</th></tr></thead>
                        <tbody>
                            @foreach ($entries as $entry)
                                <tr id="entry-{{ $entry->id }}">
                                    <td class="nowrap">{{ $entry->entry_on->format('j M Y') }}</td>
                                    <td class="wide-cell">
                                        <strong>{{ $entry->kindLabel() }}</strong>
                                        @if ($entry->kind === 'count')
                                            {{ $money($entry->amount_cents) }}
                                            @if ($entry->difference_cents === 0)
                                                <span class="pill pill-pass">Matched</span>
                                            @elseif ($entry->difference_cents < 0)
                                                <span class="pill pill-fail">{{ $money(-$entry->difference_cents) }} short</span>
                                            @else
                                                <span class="pill status-waiting">{{ $money($entry->difference_cents) }} over</span>
                                            @endif
                                        @endif
                                        @if ($entry->description) · {{ $entry->description }} @endif
                                        <br><small class="muted">{{ $entry->user?->name ?? 'Someone' }}</small>
                                        @if ($entry->kind === 'spend')
                                            @forelse ($receipts[(string) $entry->id] ?? [] as $file)
                                                <small> · <a href="{{ route('files.preview', $file) }}">{{ $file->name }}</a></small>
                                            @empty
                                                <small class="pill pill-fail">No receipt</small>
                                            @endforelse
                                        @endif
                                    </td>
                                    <td class="num">{{ $entry->kind === 'top_up' ? $money($entry->amount_cents) : ($entry->kind === 'count' && $entry->difference_cents > 0 ? $money($entry->difference_cents) : '') }}</td>
                                    <td class="num">{{ $entry->kind === 'spend' ? $money($entry->amount_cents) : ($entry->kind === 'count' && $entry->difference_cents < 0 ? $money(-$entry->difference_cents) : '') }}</td>
                                    <td class="num">{{ $money($balances[$entry->id]) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        @can('petty_cash.edit')
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('petty-cash.spend', $tin) }}" enctype="multipart/form-data" class="card">
                    @csrf
                    <h3 class="sub-title">Pay out</h3>
                    <label class="field">
                        <span>Amount (£)</span>
                        <input type="text" name="amount" inputmode="decimal" required value="{{ old('amount') }}" placeholder="4.50" @error('amount', 'spend') aria-invalid="true" @enderror>
                        @error('amount', 'spend') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>What for</span>
                        <input type="text" name="description" maxlength="160" required value="{{ old('description') }}" placeholder="e.g. Milk for the kitchen" @error('description', 'spend') aria-invalid="true" @enderror>
                        @error('description', 'spend') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Date</span>
                        <input type="date" name="entry_on" required max="{{ today()->toDateString() }}" value="{{ old('entry_on', today()->toDateString()) }}">
                        @error('entry_on', 'spend') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Receipt <small class="muted">(photo or PDF)</small></span>
                        <input type="file" name="receipt">
                        @error('receipt', 'spend') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <button type="submit" class="btn btn-primary">Record spend</button>
                </form>

                <form method="POST" action="{{ route('petty-cash.top-up', $tin) }}" class="card">
                    @csrf
                    <h3 class="sub-title">Top up</h3>
                    <label class="field">
                        <span>Amount (£)</span>
                        <input type="text" name="amount" inputmode="decimal" required placeholder="{{ number_format(max(0, $tin->float_cents - $balance) / 100, 2, '.', '') }}" @error('amount', 'topUp') aria-invalid="true" @enderror>
                        @error('amount', 'topUp') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    @if ($balance < $tin->float_cents)
                        <p class="muted small">{{ $money($tin->float_cents - $balance) }} brings it back to the float.</p>
                    @endif
                    <button type="submit" class="btn">Top up</button>
                </form>

                <form method="POST" action="{{ route('petty-cash.count', $tin) }}" class="card">
                    @csrf
                    <h3 class="sub-title">Count the cash</h3>
                    <label class="field">
                        <span>Counted (£)</span>
                        <input type="text" name="counted" inputmode="decimal" required @error('counted', 'count') aria-invalid="true" @enderror>
                        @error('counted', 'count') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Note <small class="muted">(optional)</small></span>
                        <input type="text" name="description" maxlength="160">
                    </label>
                    <button type="submit" class="btn">Record count</button>
                </form>

                <form method="POST" action="{{ route('petty-cash.update', $tin) }}" class="card">
                    @csrf
                    @method('PATCH')
                    <label class="field">
                        <span>Held by</span>
                        <select name="holder_id">
                            <option value="">Nobody</option>
                            @foreach ($people as $person)
                                <option value="{{ $person->id }}" @selected($tin->holder_id === $person->id)>{{ $person->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <div class="row-actions">
                        <button type="submit" class="btn btn-sm">Save</button>
                    </div>
                </form>
                <form method="POST" action="{{ route('petty-cash.destroy', $tin) }}" data-confirm="Remove {{ $tin->name }} and its whole ledger?">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="link-btn danger small">Remove this tin</button>
                </form>
            </aside>
        @endcan
    </div>
@endsection
