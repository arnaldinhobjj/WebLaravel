@extends('layouts.app')

@section('title', 'Customer returns')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Customer returns</h2>
            <p class="page-sub">Goods customers send back: expected, received at goods in, inspected and settled. Anything that can be sold again goes back into stock.</p>
        </div>
        @can('customer_returns.create')
            <div class="page-head-actions">
                <a href="{{ route('customer-returns.create') }}" class="btn btn-primary">Record a return</a>
            </div>
        @endcan
    </div>

    <div class="fire-status">
        <div class="card stat-card">
            <span class="muted">Expected</span>
            <strong>{{ $expected }}</strong>
        </div>
        <div class="card stat-card">
            <span class="muted">To inspect</span>
            <strong>{{ $toInspect }}</strong>
        </div>
        <div @class(['card', 'stat-card', 'is-bad' => $late > 0])>
            <span class="muted">Late</span>
            <strong>{{ $late }}</strong>
        </div>
        <div class="card stat-card">
            <span class="muted">Refunded this month</span>
            <strong>{{ \App\Models\PurchaseOrder::money($refundedThisMonthCents) }}</strong>
        </div>
    </div>

    <nav class="tabs" aria-label="Customer returns">
        @foreach (\App\Models\CustomerReturn::TABS as $key => $label)
            <a href="{{ route('customer-returns.index', ['tab' => $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    @if ($returns->isEmpty())
        <div class="empty-state"><p><strong>{{ $tab === 'open' ? 'Nothing coming back.' : 'No returns here.' }}</strong></p></div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Number</th><th>Customer</th><th>What</th><th>Why</th><th>Status</th></tr></thead>
                <tbody>
                    @foreach ($returns as $return)
                        <tr>
                            <td class="nowrap"><a href="{{ route('customer-returns.show', $return) }}">{{ $return->number() }}</a></td>
                            <td>{{ $return->customer }}@if ($return->order_reference) <div class="muted small">Order {{ $return->order_reference }}</div> @endif</td>
                            <td class="wide-cell">{{ $return->quantity }} × {{ $return->item }}</td>
                            <td>{{ \App\Models\CustomerReturn::REASONS[$return->reason] }}</td>
                            <td>
                                <span @class(['pill', 'status-waiting' => $return->status === 'received', 'pill-pass' => $return->status === 'closed', 'status-closed' => $return->status === 'cancelled'])>{{ \App\Models\CustomerReturn::STATUSES[$return->status] }}</span>
                                @if ($return->isLate()) <div class="due-badge is-overdue">late</div> @endif
                                @if ($return->outcome) <div class="muted small">{{ \App\Models\CustomerReturn::OUTCOMES[$return->outcome] }}@if ($return->refund_cents !== null) · {{ \App\Models\PurchaseOrder::money($return->refund_cents) }}@endif</div> @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $returns->links() }}
    @endif
@endsection
