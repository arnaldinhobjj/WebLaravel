@extends('layouts.app')

@section('title', 'Invoices')

@php
    $link = fn (array $changes) => route('invoices.index', array_filter(array_merge(['tab' => $tab === 'approve' ? null : $tab] + $filters, $changes), fn ($v) => $v !== null && $v !== ''));
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Invoices <x-icon name="receipt" :size="26" class="title-icon" /></h2>
            <p class="page-sub">
                Supplier invoices, checked against purchase orders. Unpaid: <strong>{{ \App\Models\PurchaseOrder::money($outstanding) }}</strong>.
                @if ($overdue > 0) <strong class="text-danger">{{ \App\Models\PurchaseOrder::money($overdue) }} overdue.</strong>@endif
            </p>
        </div>
        <div class="page-head-actions">
            <a href="{{ route('invoices.export', array_filter($filters)) }}" class="btn"><x-icon name="download" :size="16" /> Export CSV</a>
            @can('invoices.create')
                <a href="{{ route('invoices.create') }}" class="btn btn-primary"><x-icon name="plus" :size="16" /> Log an invoice</a>
            @endcan
        </div>
    </div>

    <nav class="tabs" aria-label="Invoices">
        @foreach (\App\Models\Invoice::TABS as $key => $label)
            <a href="{{ $link(['tab' => $key === 'approve' ? null : $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>
                {{ $label }} <span class="tab-count">{{ $counts[$key] }}</span>
            </a>
        @endforeach
    </nav>

    <form method="GET" action="{{ route('invoices.index') }}" class="filters" data-auto-submit>
        @if ($tab !== 'approve') <input type="hidden" name="tab" value="{{ $tab }}"> @endif
        <label class="field-inline directory-search">
            <span class="sr-only">Search invoices</span>
            <x-icon name="search" :size="16" />
            <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Invoice number" autocomplete="off">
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

    @if ($invoices->isEmpty())
        <div class="empty-state">
            <x-icon name="receipt" :size="28" />
            <p><strong>No invoices here.</strong></p>
        </div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Invoice</th><th>Supplier</th><th>Order</th><th>Due</th><th>Status</th><th class="num">Amount</th></tr></thead>
                <tbody>
                    @foreach ($invoices as $invoice)
                        <tr>
                            <td><a href="{{ route('invoices.show', $invoice) }}"><strong>{{ $invoice->number }}</strong></a></td>
                            <td>{{ $invoice->supplier->name }}</td>
                            <td>
                                @if ($invoice->purchaseOrder)
                                    #{{ $invoice->purchase_order_id }}
                                    @if ($invoice->differenceFromOrderCents() !== 0) <span class="pill pill-fail">Doesn’t match</span> @endif
                                @else
                                    <span class="muted">None</span>
                                @endif
                            </td>
                            <td class="nowrap">
                                @if ($invoice->status === 'paid')
                                    <span class="muted">Paid {{ $invoice->paid_on->format('j M Y') }}</span>
                                @else
                                    <span @class(['due-badge', 'is-overdue' => $invoice->isOverdue()])>{{ $invoice->due_on->format('j M Y') }}</span>
                                @endif
                            </td>
                            <td>@include('invoices._status')</td>
                            <td class="num nowrap">{{ \App\Models\PurchaseOrder::money($invoice->amount_cents) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $invoices->links() }}
    @endif
@endsection
