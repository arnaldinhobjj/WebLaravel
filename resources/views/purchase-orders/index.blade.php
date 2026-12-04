@extends('layouts.app')

@section('title', 'Purchase orders')

@php
    $link = fn (array $changes) => route('purchase-orders.index', array_filter(array_merge(['tab' => $tab === 'open' ? null : $tab] + $filters, $changes), fn ($v) => $v !== null && $v !== ''));
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Purchase orders <x-icon name="receipt" :size="26" class="title-icon" /></h2>
            <p class="page-sub">
                What is being bought, from whom and who approved it. Open orders: <strong>{{ \App\Models\PurchaseOrder::money($openValue) }}</strong>.
                @if (($counts['approve'] ?? 0) > 0) <strong class="text-danger">{{ $counts['approve'] }} waiting for you.</strong>@endif
            </p>
        </div>
        <div class="page-head-actions">
            <a href="{{ route('purchase-orders.export', array_filter($filters)) }}" class="btn"><x-icon name="download" :size="16" /> Export CSV</a>
            @can('purchase_orders.create')
                <a href="{{ route('purchase-orders.create') }}" class="btn btn-primary"><x-icon name="plus" :size="16" /> New purchase order</a>
            @endcan
        </div>
    </div>

    <nav class="tabs" aria-label="Purchase orders">
        @foreach ($tabs as $key => $label)
            <a href="{{ $link(['tab' => $key === 'open' ? null : $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>
                {{ $label }} <span class="tab-count">{{ $counts[$key] }}</span>
            </a>
        @endforeach
    </nav>

    <form method="GET" action="{{ route('purchase-orders.index') }}" class="filters" data-auto-submit>
        @if ($tab !== 'open') <input type="hidden" name="tab" value="{{ $tab }}"> @endif
        <label class="field-inline directory-search">
            <span class="sr-only">Search purchase orders</span>
            <x-icon name="search" :size="16" />
            <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Title or number" autocomplete="off">
        </label>
        <label class="field-inline">
            <span>Supplier</span>
            <select name="supplier">
                <option value="">Any</option>
                @foreach ($suppliers as $choice)
                    <option value="{{ $choice->id }}" @selected($filters['supplier'] === (string) $choice->id)>{{ $choice->name }}</option>
                @endforeach
            </select>
        </label>
        <noscript><button type="submit" class="btn">Search</button></noscript>
    </form>

    @if ($orders->isEmpty())
        <div class="empty-state">
            <x-icon name="receipt" :size="28" />
            <p><strong>{{ $tab === 'approve' ? 'Nothing waiting for approval.' : 'No purchase orders here.' }}</strong></p>
        </div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Order</th><th>Supplier</th><th>Status</th><th>Requested by</th><th>Needed by</th><th class="num">Total</th></tr></thead>
                <tbody>
                    @foreach ($orders as $order)
                        <tr>
                            <td><a href="{{ route('purchase-orders.show', $order) }}"><strong>#{{ $order->id }} {{ $order->title }}</strong></a></td>
                            <td>{{ $order->supplier->name }}</td>
                            <td>@include('purchase-orders._status')</td>
                            <td>{{ $order->requester?->name ?? '—' }}</td>
                            <td class="nowrap">
                                @if ($order->needed_by)
                                    <span @class(['due-badge', 'is-overdue' => $order->isLate()])>{{ $order->needed_by->format('j M Y') }}</span>
                                @else
                                    <span class="muted">—</span>
                                @endif
                            </td>
                            <td class="num nowrap">{{ \App\Models\PurchaseOrder::money($order->total_cents) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $orders->links() }}
    @endif
@endsection
