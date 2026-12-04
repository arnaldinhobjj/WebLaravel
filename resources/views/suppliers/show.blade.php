@extends('layouts.app')

@section('title', $supplier->name)

@section('content')
    <a href="{{ route('suppliers.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Suppliers</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $supplier->name }}</h2>
            <p class="page-sub">{{ $supplier->categoryLabel() }} · @include('suppliers._status')</p>
        </div>
        <div class="page-head-actions">
            @if ($supplier->canBeOrderedFrom())
                @can('purchase_orders.create')
                    <a href="{{ route('purchase-orders.create', ['supplier' => $supplier->id]) }}" class="btn"><x-icon name="receipt" :size="16" /> New purchase order</a>
                @endcan
            @endif
            @can('suppliers.edit')
                <a href="{{ route('suppliers.edit', $supplier) }}" class="btn">Edit</a>
            @endcan
        </div>
    </div>

    @unless ($supplier->canBeOrderedFrom())
        <p class="notice notice-warning">{{ $supplier->name }} is {{ mb_strtolower($supplier->statusLabel()) }}: new purchase orders can’t go to it.</p>
    @endunless

    <div class="ticket-layout">
        <div>
            @if ($orders !== null)
                <h3 class="sub-title">Purchase orders</h3>
                @if ($orders->isEmpty())
                    <p class="muted">Nothing ordered from {{ $supplier->name }} yet.</p>
                @else
                    <div class="card table-scroll">
                        <table class="access-table">
                            <thead><tr><th>Order</th><th>Status</th><th>Requested by</th><th class="num">Total</th></tr></thead>
                            <tbody>
                                @foreach ($orders as $order)
                                    <tr>
                                        <td><a href="{{ route('purchase-orders.show', $order) }}">#{{ $order->id }} {{ $order->title }}</a></td>
                                        <td>@include('purchase-orders._status')</td>
                                        <td>{{ $order->requester?->name ?? '—' }}</td>
                                        <td class="num nowrap">{{ \App\Models\PurchaseOrder::money($order->total_cents) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            @endif
            @if ($contracts !== null)
                <h3 class="sub-title">Contracts @can('contracts.create') <a href="{{ route('contracts.create', ['supplier' => $supplier->id]) }}" class="link-btn small">Add</a> @endcan</h3>
                @if ($contracts->isEmpty())
                    <p class="muted">No contracts with {{ $supplier->name }}.</p>
                @else
                    <div class="card table-scroll">
                        <table class="access-table">
                            <thead><tr><th>Contract</th><th>State</th><th class="num">A year</th></tr></thead>
                            <tbody>
                                @foreach ($contracts as $contract)
                                    <tr>
                                        <td><a href="{{ route('contracts.show', $contract) }}">{{ $contract->title }}</a></td>
                                        <td class="nowrap">@include('contracts._state')</td>
                                        <td class="num nowrap">{{ $contract->annual_value_cents === null ? '—' : \App\Models\PurchaseOrder::money($contract->annual_value_cents) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            @endif
            @if ($shipments !== null && $shipments->isNotEmpty())
                <h3 class="sub-title">Shipments</h3>
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Shipment</th><th>Expected</th><th>Status</th></tr></thead>
                        <tbody>
                            @foreach ($shipments as $shipment)
                                <tr>
                                    <td><a href="{{ route('shipments.index', ['tab' => 'all', 'q' => '#'.$shipment->id]) }}">#{{ $shipment->id }} {{ $shipment->title }}</a></td>
                                    <td class="nowrap">{{ $shipment->expected_on?->format('j M Y') ?? '—' }}</td>
                                    <td>@include('shipments._status')</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @if ($supplier->notes)
                <h3 class="sub-title">Notes</h3>
                <div class="card prose">{!! nl2br(e($supplier->notes)) !!}</div>
            @endif
        </div>

        <aside class="ticket-sidebar">
            <div class="card">
                <dl class="profile-facts">
                    <dt>Contact</dt><dd>{{ $supplier->contact_name ?? '—' }}</dd>
                    <dt>Email</dt><dd>@if ($supplier->email)<a href="mailto:{{ $supplier->email }}">{{ $supplier->email }}</a>@else — @endif</dd>
                    <dt>Phone</dt><dd>@if ($supplier->phone)<a href="tel:{{ preg_replace('/[^\d+]/', '', $supplier->phone) }}">{{ $supplier->phone }}</a>@else — @endif</dd>
                    <dt>Account</dt><dd>{{ $supplier->account_number ?? '—' }}</dd>
                </dl>
            </div>
            @can('suppliers.delete')
                <form method="POST" action="{{ route('suppliers.destroy', $supplier) }}" data-confirm="Remove {{ $supplier->name }}?">
                    @csrf
                    @method('DELETE')
                    <p><button type="submit" class="link-btn danger">Remove this supplier</button></p>
                </form>
            @endcan
        </aside>
    </div>
@endsection
