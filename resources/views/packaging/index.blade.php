@extends('layouts.app')

@section('title', 'Returnable packaging')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Returnable packaging</h2>
            <p class="page-sub">Pallets, roll cages and crates that come in with deliveries and go back out. Record each movement so we know whose packaging we’re holding, and what’s still out with others.</p>
        </div>
    </div>

    <div class="fire-status">
        <div class="card stat-card">
            <span class="muted">We hold of theirs</span>
            <strong>{{ $weHold }}</strong>
        </div>
        <div class="card stat-card">
            <span class="muted">They hold of ours</span>
            <strong>{{ $theyHold }}@if ($theirDepositCents > 0) · {{ \App\Models\PurchaseOrder::money($theirDepositCents) }}@endif</strong>
        </div>
        <div @class(['card', 'stat-card', 'is-bad' => $idle > 0])>
            <span class="muted">Not moved in {{ \App\Models\PackagingMovement::IDLE_DAYS }} days</span>
            <strong>{{ $idle }}</strong>
        </div>
    </div>

    <div @class(['ticket-layout' => auth()->user()->can('packaging.create') || auth()->user()->can('packaging.edit')])>
        <div>
            <h3 class="sub-title">Balances</h3>
            @if ($balances->isEmpty())
                <div class="empty-state"><p><strong>Everything’s square.</strong></p></div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>With</th><th>Packaging</th><th>Balance</th><th>Deposit</th><th>Last moved</th></tr></thead>
                        <tbody>
                            @foreach ($balances as $row)
                                <tr>
                                    <td><strong>{{ $row['counterparty'] }}</strong></td>
                                    <td>{{ $row['type']->name }}</td>
                                    <td class="nowrap">{{ $row['balance'] > 0 ? "We hold {$row['balance']} of theirs" : 'They hold '.abs($row['balance']).' of ours' }}</td>
                                    <td class="nowrap">{{ $row['deposit_cents'] > 0 ? \App\Models\PurchaseOrder::money($row['deposit_cents']) : '—' }}</td>
                                    <td class="nowrap">
                                        {{ $row['last_moved_on']->format('j M Y') }}
                                        @if ($row['idle']) <div class="due-badge is-overdue">over {{ \App\Models\PackagingMovement::IDLE_DAYS }} days</div> @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <h3 class="sub-title">Recent movements</h3>
            @if ($movements->isEmpty())
                <div class="empty-state"><p><strong>Nothing recorded yet.</strong></p></div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Date</th><th>Movement</th><th>With</th><th>Reference</th><th>Recorded by</th></tr></thead>
                        <tbody>
                            @foreach ($movements as $movement)
                                <tr>
                                    <td class="nowrap">{{ $movement->moved_on->format('j M Y') }}</td>
                                    <td>
                                        <span @class(['pill', 'pill-pass' => $movement->direction === 'out'])>{{ \App\Models\PackagingMovement::DIRECTIONS[$movement->direction] }}</span>
                                        {{ $movement->quantity }} × {{ $movement->type->name }}
                                    </td>
                                    <td>{{ $movement->counterparty }}</td>
                                    <td class="wide-cell">{{ $movement->reference ?? '—' }}@if ($movement->notes) <div class="muted small">{{ $movement->notes }}</div> @endif</td>
                                    <td class="nowrap">{{ $movement->recordedBy?->name ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        @if (auth()->user()->can('packaging.create') || auth()->user()->can('packaging.edit'))
            <aside class="ticket-sidebar">
                @can('packaging.create')
                    <form method="POST" action="{{ route('packaging.store') }}" class="card">
                        @csrf
                        <h3 class="sub-title">Record a movement</h3>
                        @if ($types->where('is_active', true)->isEmpty())
                            <p class="muted">Add a kind of packaging first.</p>
                        @else
                            <label class="field">
                                <span>Packaging</span>
                                <select name="packaging_type_id" required @error('packaging_type_id', 'movement') aria-invalid="true" @enderror>
                                    <option value="">Choose…</option>
                                    @foreach ($types->where('is_active', true) as $type)
                                        <option value="{{ $type->id }}" @selected((string) old('packaging_type_id') === (string) $type->id)>{{ $type->name }}</option>
                                    @endforeach
                                </select>
                                @error('packaging_type_id', 'movement') <p class="field-error">{{ $message }}</p> @enderror
                            </label>
                            <fieldset class="field">
                                <legend>Which way</legend>
                                @foreach (\App\Models\PackagingMovement::DIRECTIONS as $key => $label)
                                    <label class="check"><input type="radio" name="direction" value="{{ $key }}" required @checked(old('direction', 'in') === $key)> {{ $label }}</label>
                                @endforeach
                                @error('direction', 'movement') <p class="field-error">{{ $message }}</p> @enderror
                            </fieldset>
                            <label class="field">
                                <span>From or to</span>
                                <input type="text" name="counterparty" maxlength="120" required list="packaging-counterparties" value="{{ old('counterparty') }}" placeholder="Supplier or haulier" @error('counterparty', 'movement') aria-invalid="true" @enderror>
                                <datalist id="packaging-counterparties">
                                    @foreach ($counterparties as $name)
                                        <option value="{{ $name }}"></option>
                                    @endforeach
                                </datalist>
                                @error('counterparty', 'movement') <p class="field-error">{{ $message }}</p> @enderror
                            </label>
                            <div class="field-row field-row-2">
                                <label class="field">
                                    <span>How many</span>
                                    <input type="number" name="quantity" min="1" max="10000" required value="{{ old('quantity') }}" @error('quantity', 'movement') aria-invalid="true" @enderror>
                                    @error('quantity', 'movement') <p class="field-error">{{ $message }}</p> @enderror
                                </label>
                                <label class="field">
                                    <span>On</span>
                                    <input type="date" name="moved_on" required max="{{ today()->toDateString() }}" value="{{ old('moved_on', today()->toDateString()) }}" @error('moved_on', 'movement') aria-invalid="true" @enderror>
                                    @error('moved_on', 'movement') <p class="field-error">{{ $message }}</p> @enderror
                                </label>
                            </div>
                            <label class="field">
                                <span>Reference <small class="muted">(optional)</small></span>
                                <input type="text" name="reference" maxlength="60" value="{{ old('reference') }}" placeholder="e.g. delivery note number">
                            </label>
                            <label class="field">
                                <span>Notes <small class="muted">(optional)</small></span>
                                <input type="text" name="notes" maxlength="300" value="{{ old('notes') }}">
                            </label>
                            <button type="submit" class="btn btn-primary">Record</button>
                        @endif
                    </form>
                @endcan

                @can('packaging.edit')
                    <div class="card">
                        <h3 class="sub-title">Kinds of packaging</h3>
                        @if ($types->isNotEmpty())
                            <ul class="plain-list">
                                @foreach ($types as $type)
                                    <li>
                                        <span @class(['muted' => ! $type->is_active])>{{ $type->name }}@if ($type->deposit_cents) · {{ \App\Models\PurchaseOrder::money($type->deposit_cents) }} deposit @endif</span>
                                        <form method="POST" action="{{ route('packaging.types.toggle', $type) }}" class="inline-form">@csrf<button type="submit" class="link-btn small">{{ $type->is_active ? 'Stop offering' : 'Use again' }}</button></form>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                        <form method="POST" action="{{ route('packaging.types.store') }}">
                            @csrf
                            <label class="field">
                                <span>Name</span>
                                <input type="text" name="name" maxlength="80" required value="{{ old('name') }}" placeholder="e.g. CHEP pallet" @error('name', 'type') aria-invalid="true" @enderror>
                                @error('name', 'type') <p class="field-error">{{ $message }}</p> @enderror
                            </label>
                            <label class="field">
                                <span>Deposit, £ <small class="muted">(optional)</small></span>
                                <input type="text" name="deposit" inputmode="decimal" value="{{ old('deposit') }}" @error('deposit', 'type') aria-invalid="true" @enderror>
                                @error('deposit', 'type') <p class="field-error">{{ $message }}</p> @enderror
                            </label>
                            <button type="submit" class="btn">Add</button>
                        </form>
                    </div>
                @endcan
            </aside>
        @endif
    </div>
@endsection
