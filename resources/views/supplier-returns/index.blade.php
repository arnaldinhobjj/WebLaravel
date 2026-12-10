@extends('layouts.app')

@section('title', 'Returns to supplier')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Returns to supplier</h2>
            <p class="page-sub">Faulty, damaged or unwanted goods going back: authorised by the supplier, sent, then credited.</p>
        </div>
        @can('supplier_returns.create')
            <div class="page-head-actions">
                <a href="{{ route('supplier-returns.create') }}" class="btn btn-primary">Start a return</a>
            </div>
        @endcan
    </div>

    <div class="fire-status">
        <div class="card stat-card"><span class="muted">Waiting for authorisation</span><strong>{{ $counts['requested'] ?? 0 }}</strong></div>
        <div class="card stat-card"><span class="muted">To send</span><strong>{{ $counts['authorised'] ?? 0 }}</strong></div>
        <div class="card stat-card"><span class="muted">Waiting for credit</span><strong>{{ $counts['sent'] ?? 0 }}</strong></div>
        <div @class(['card', 'stat-card', 'is-bad' => $late > 0])><span class="muted">Late</span><strong>{{ $late }}</strong></div>
        <div class="card stat-card"><span class="muted">Credited this year</span><strong>{{ \App\Models\PurchaseOrder::money($creditedThisYearCents) }}</strong></div>
    </div>

    <nav class="tabs" aria-label="Returns">
        @foreach (\App\Models\SupplierReturn::TABS as $key => $label)
            <a href="{{ route('supplier-returns.index', ['tab' => $key, 'supplier' => $supplier?->id]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    @if ($supplier)
        <p class="muted">Returns to {{ $supplier->name }} only. <a href="{{ route('supplier-returns.index', ['tab' => $tab]) }}">Show all suppliers</a></p>
    @endif

    @if ($returns->isEmpty())
        <div class="empty-state"><p><strong>{{ $tab === 'open' ? 'Nothing on its way back.' : 'No returns here.' }}</strong></p></div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Return</th><th>Supplier</th><th>Items</th><th>Value</th><th>Status</th></tr></thead>
                <tbody>
                    @foreach ($returns as $return)
                        <tr>
                            <td class="nowrap"><a href="{{ route('supplier-returns.show', $return) }}">{{ $return->number() }}</a> <div class="muted small">{{ $return->created_at->format('j M Y') }}</div></td>
                            <td>{{ $return->supplier->name }} <div class="muted small">{{ \App\Models\SupplierReturn::REASONS[$return->reason] }}@if ($return->rma_reference) · {{ $return->rma_reference }}@endif</div></td>
                            <td class="wide-cell">{{ $return->lines->map(fn ($line) => "{$line->quantity} × {$line->description}")->implode(', ') }}</td>
                            <td class="nowrap">{{ $return->valueCents() > 0 ? \App\Models\PurchaseOrder::money($return->valueCents()) : '—' }}</td>
                            <td>
                                <span @class(['pill', 'pill-pass' => $return->status === 'credited', 'status-closed' => $return->status === 'closed'])>{{ \App\Models\SupplierReturn::STATUSES[$return->status] }}</span>
                                @if ($return->isLate()) <div class="due-badge is-overdue">{{ $return->status === 'sent' ? 'sent '.$return->sent_on->format('j M') : 'authorised '.$return->authorised_on->format('j M') }}</div> @endif
                                @if ($return->status === 'credited') <div class="muted small">{{ \App\Models\PurchaseOrder::money((int) $return->credit_cents) }}</div> @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $returns->links() }}
    @endif
@endsection
