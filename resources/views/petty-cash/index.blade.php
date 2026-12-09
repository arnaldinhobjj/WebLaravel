@extends('layouts.app')

@section('title', 'Petty cash')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Petty cash <x-icon name="receipt" :size="26" class="title-icon" /></h2>
            <p class="page-sub">Cash tins for small purchases up to {{ \App\Models\PurchaseOrder::money(\App\Models\PettyCashEntry::MAX_SPEND_CENTS) }}. Record each spend with its receipt and count the cash regularly.</p>
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            @if ($tins->isEmpty())
                <div class="empty-state">
                    <x-icon name="receipt" :size="28" />
                    <p><strong>No petty cash tins yet.</strong></p>
                </div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Tin</th><th>Held by</th><th class="num">Float</th><th class="num">Balance</th><th>Last count</th></tr></thead>
                        <tbody>
                            @foreach ($tins as $tin)
                                @php $count = $counts[$tin->id]; @endphp
                                <tr>
                                    <td class="wide-cell"><a href="{{ route('petty-cash.show', $tin) }}"><strong>{{ $tin->name }}</strong></a></td>
                                    <td>{{ $tin->holder?->name ?? '—' }}</td>
                                    <td class="num">{{ \App\Models\PurchaseOrder::money($tin->float_cents) }}</td>
                                    <td class="num"><strong>{{ \App\Models\PurchaseOrder::money($balances[$tin->id]) }}</strong></td>
                                    <td class="nowrap">
                                        @if ($count === null)
                                            <span class="muted">Never counted</span>
                                        @else
                                            {{ $count->entry_on->format('j M') }}
                                            @if ($count->difference_cents === 0)
                                                <span class="pill pill-pass">Matched</span>
                                            @elseif ($count->difference_cents < 0)
                                                <span class="pill pill-fail">{{ \App\Models\PurchaseOrder::money(-$count->difference_cents) }} short</span>
                                            @else
                                                <span class="pill status-waiting">{{ \App\Models\PurchaseOrder::money($count->difference_cents) }} over</span>
                                            @endif
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        @can('petty_cash.edit')
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('petty-cash.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Add a tin</h3>
                    <label class="field">
                        <span>Name</span>
                        <input type="text" name="name" maxlength="80" required value="{{ old('name') }}" placeholder="e.g. Reception tin" @error('name') aria-invalid="true" @enderror>
                        @error('name') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Opening float (£)</span>
                        <input type="text" name="float" inputmode="decimal" required value="{{ old('float') }}" placeholder="150.00" @error('float') aria-invalid="true" @enderror>
                        @error('float') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Held by</span>
                        <select name="holder_id">
                            <option value="">Nobody yet</option>
                            @foreach ($people as $person)
                                <option value="{{ $person->id }}" @selected((string) old('holder_id') === (string) $person->id)>{{ $person->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button type="submit" class="btn btn-primary">Add tin</button>
                </form>
            </aside>
        @endcan
    </div>
@endsection
