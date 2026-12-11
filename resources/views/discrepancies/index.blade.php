@extends('layouts.app')

@section('title', 'Delivery discrepancies')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Delivery discrepancies</h2>
            <p class="page-sub">Deliveries that arrived short, over, damaged or wrong, until the supplier puts them right.</p>
        </div>
        @can('discrepancies.create')
            <div class="page-head-actions">
                <a href="{{ route('discrepancies.create') }}" class="btn btn-primary">Record a discrepancy</a>
            </div>
        @endcan
    </div>

    <div class="fire-status">
        <div class="card stat-card">
            <span class="muted">Open</span>
            <strong>{{ $openCount }}@if ($atStakeCents > 0) · {{ \App\Models\PurchaseOrder::money($atStakeCents) }}@endif</strong>
        </div>
        <div @class(['card', 'stat-card', 'is-bad' => $toChase > 0])>
            <span class="muted">With the supplier over {{ \App\Models\DeliveryDiscrepancy::CHASE_DAYS }} days</span>
            <strong>{{ $toChase }}</strong>
        </div>
        <div class="card stat-card">
            <span class="muted">Credited this year</span>
            <strong>{{ \App\Models\PurchaseOrder::money($creditedThisYearCents) }}</strong>
        </div>
    </div>

    <nav class="tabs" aria-label="Delivery discrepancies">
        @foreach (\App\Models\DeliveryDiscrepancy::TABS as $key => $label)
            <a href="{{ route('discrepancies.index', ['tab' => $key, 'supplier' => $supplier?->id]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    <form method="GET" action="{{ route('discrepancies.index') }}" class="filters" data-auto-submit>
        <input type="hidden" name="tab" value="{{ $tab }}">
        <label class="field">
            <span>Supplier</span>
            <select name="supplier">
                <option value="">All suppliers</option>
                @foreach ($suppliers as $choice)
                    <option value="{{ $choice->id }}" @selected($supplier?->id === $choice->id)>{{ $choice->name }}</option>
                @endforeach
            </select>
        </label>
    </form>

    @if ($discrepancies->isEmpty())
        <div class="empty-state"><p><strong>{{ $tab === 'open' ? 'Nothing open.' : 'No discrepancies here.' }}</strong></p></div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Arrived</th><th>Supplier</th><th>What</th><th>Value</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    @foreach ($discrepancies as $discrepancy)
                        <tr>
                            <td class="nowrap">{{ $discrepancy->received_on->format('j M Y') }}</td>
                            <td>{{ $discrepancy->supplier?->name ?? '—' }} @if ($discrepancy->purchaseOrder) <div class="muted small">@can('purchase_orders.view')<a href="{{ route('purchase-orders.show', $discrepancy->purchaseOrder) }}">{{ $discrepancy->purchaseOrder->title }}</a>@else{{ $discrepancy->purchaseOrder->title }}@endcan</div> @endif</td>
                            <td class="wide-cell">
                                {{ $discrepancy->item }}
                                <div class="muted small">{{ \App\Models\DeliveryDiscrepancy::KINDS[$discrepancy->kind] }}@if ($discrepancy->quantities()) · {{ $discrepancy->quantities() }}@endif</div>
                                @if ($discrepancy->details) <div class="muted small">{{ $discrepancy->details }}</div> @endif
                            </td>
                            <td class="nowrap">{{ $discrepancy->value_cents !== null ? \App\Models\PurchaseOrder::money($discrepancy->value_cents) : '—' }}</td>
                            <td>
                                <span @class(['pill', 'pill-pass' => $discrepancy->status === 'resolved', 'status-closed' => $discrepancy->status === 'written_off'])>{{ \App\Models\DeliveryDiscrepancy::STATUSES[$discrepancy->status] }}</span>
                                @if ($discrepancy->needsChasing())
                                    <div class="due-badge is-overdue">raised {{ $discrepancy->raised_on->format('j M') }}</div>
                                @elseif ($discrepancy->status === 'raised' && $discrepancy->raised_on)
                                    <div class="muted small">raised {{ $discrepancy->raised_on->format('j M') }}@if ($discrepancy->supplier_reference) · {{ $discrepancy->supplier_reference }}@endif</div>
                                @elseif ($discrepancy->outcome)
                                    <div class="muted small">{{ \App\Models\DeliveryDiscrepancy::OUTCOMES[$discrepancy->outcome] }}@if ($discrepancy->credit_cents !== null) · {{ \App\Models\PurchaseOrder::money($discrepancy->credit_cents) }}@endif</div>
                                @endif
                            </td>
                            <td>
                                @can('discrepancies.edit')
                                    <a href="{{ route('discrepancies.edit', $discrepancy) }}" class="btn btn-sm">Edit</a>
                                @endcan
                                @if ($discrepancy->isOpen() && $discrepancy->supplier_id)
                                    @can('supplier_returns.create')
                                        <a href="{{ route('supplier-returns.create', ['discrepancy' => $discrepancy->id]) }}" class="btn btn-sm">Send back</a>
                                    @endcan
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $discrepancies->links() }}
    @endif
@endsection
