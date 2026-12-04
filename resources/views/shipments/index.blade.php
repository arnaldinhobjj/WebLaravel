@extends('layouts.app')

@section('title', 'Shipments')

@php
    $link = fn (array $changes) => route('shipments.index', array_filter(array_merge(['tab' => $tab === 'today' ? null : $tab] + $filters, $changes), fn ($v) => $v !== null && $v !== ''));
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Shipments <x-icon name="truck" :size="26" class="title-icon" /></h2>
            <p class="page-sub">Deliveries coming in and consignments going out.@if ($counts['late'] > 0) <strong class="text-danger">{{ $counts['late'] }} late.</strong>@endif</p>
        </div>
        <div class="page-head-actions">
            @can('shipments.create')
                <a href="{{ route('shipments.create', ['direction' => 'outbound']) }}" class="btn"><x-icon name="plus" :size="16" /> Outbound</a>
                <a href="{{ route('shipments.create') }}" class="btn btn-primary"><x-icon name="plus" :size="16" /> Expected delivery</a>
            @endcan
        </div>
    </div>

    <nav class="tabs" aria-label="Shipments">
        @foreach (\App\Models\Shipment::TABS as $key => $label)
            <a href="{{ $link(['tab' => $key === 'today' ? null : $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>
                {{ $label }} <span class="tab-count">{{ $counts[$key] }}</span>
            </a>
        @endforeach
    </nav>

    <form method="GET" action="{{ route('shipments.index') }}" class="filters" data-auto-submit>
        @if ($tab !== 'today') <input type="hidden" name="tab" value="{{ $tab }}"> @endif
        <label class="field-inline directory-search">
            <span class="sr-only">Search shipments</span>
            <x-icon name="search" :size="16" />
            <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="What, who, tracking or #number" autocomplete="off">
        </label>
        <label class="field-inline">
            <span>Direction</span>
            <select name="direction">
                <option value="">Both</option>
                @foreach (\App\Models\Shipment::DIRECTIONS as $value => $label)
                    <option value="{{ $value }}" @selected($filters['direction'] === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <noscript><button type="submit" class="btn">Search</button></noscript>
    </form>

    @if ($shipments->isEmpty())
        <div class="empty-state">
            <x-icon name="truck" :size="28" />
            <p><strong>{{ $tab === 'today' ? 'Nothing expected today.' : 'No shipments here.' }}</strong></p>
        </div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Shipment</th><th>From / to</th><th>Carrier</th><th>Expected</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    @foreach ($shipments as $shipment)
                        <tr>
                            <td>
                                <strong>#{{ $shipment->id }} {{ $shipment->title }}</strong>
                                <br><span class="muted small">
                                    {{ \App\Models\Shipment::DIRECTIONS[$shipment->direction] }}{{ $shipment->packages ? ' · '.$shipment->packages.' '.str('package')->plural($shipment->packages) : '' }}{{ $shipment->building ? ' · '.$shipment->building->label() : '' }}
                                    @if ($shipment->purchaseOrder)
                                        · @can('purchase_orders.view')<a href="{{ route('purchase-orders.show', $shipment->purchaseOrder) }}">PO #{{ $shipment->purchase_order_id }}</a>@else PO #{{ $shipment->purchase_order_id }} @endcan
                                    @endif
                                </span>
                                @if ($shipment->notes) <br><span class="small">{{ $shipment->notes }}</span> @endif
                            </td>
                            <td>
                                @if ($shipment->supplier)
                                    <a href="{{ route('suppliers.show', $shipment->supplier) }}">{{ $shipment->supplier->name }}</a>
                                @else
                                    {{ $shipment->counterparty ?? '—' }}
                                @endif
                            </td>
                            <td>
                                {{ $shipment->carrier ?? '—' }}
                                @if ($shipment->tracking_number)
                                    <br>@if ($url = $shipment->trackingUrl())<a href="{{ $url }}" target="_blank" rel="noopener noreferrer" class="small">{{ $shipment->tracking_number }}</a>@else<span class="muted small">{{ $shipment->tracking_number }}</span>@endif
                                @endif
                            </td>
                            <td class="nowrap">
                                @if ($shipment->expected_on)
                                    <span @class(['due-badge', 'is-overdue' => $shipment->isLate()])>{{ $shipment->expected_on->isToday() ? 'Today' : $shipment->expected_on->format('j M Y') }}</span>
                                @else
                                    <span class="muted">—</span>
                                @endif
                            </td>
                            <td>
                                @include('shipments._status')
                                @if ($shipment->arrived_at)
                                    <br><span class="muted small">{{ $shipment->arrived_at->format('j M, H:i') }}{{ $shipment->handler ? ' · '.$shipment->handler->name : '' }}</span>
                                @endif
                            </td>
                            <td>
                                @can('shipments.edit')
                                    <div class="row-actions">
                                        @if ($shipment->isOpen())
                                            <form method="POST" action="{{ route('shipments.status', $shipment) }}">
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="status" value="arrived">
                                                <button type="submit" class="btn btn-primary btn-sm">{{ $shipment->isInbound() ? 'Received' : 'Delivered' }}</button>
                                            </form>
                                            @if ($shipment->status === 'booked')
                                                <form method="POST" action="{{ route('shipments.status', $shipment) }}">
                                                    @csrf
                                                    @method('PATCH')
                                                    <input type="hidden" name="status" value="in_transit">
                                                    <button type="submit" class="btn btn-sm">In transit</button>
                                                </form>
                                            @endif
                                        @endif
                                        <a href="{{ route('shipments.edit', $shipment) }}">Edit</a>
                                    </div>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $shipments->links() }}
    @endif
@endsection
