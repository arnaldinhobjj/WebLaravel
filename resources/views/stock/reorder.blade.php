@extends('layouts.app')

@section('title', 'Reorder suggestions')

@section('content')
    <a href="{{ route('stock.index', ['tab' => 'low']) }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Stock</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">Reorder suggestions</h2>
            <p class="page-sub">Everything below its minimum, less what’s already on an open purchase order, grouped by who it’s bought from. Untick anything you don’t want, change the quantities, and raise one draft order per supplier.</p>
        </div>
    </div>

    @if ($groups->isEmpty())
        <div class="empty-state"><p><strong>Nothing to reorder.</strong>@if ($covered->isNotEmpty()) Everything below its minimum is already on order.@endif</p></div>
    @endif

    @foreach ($groups as $group)
        @php($supplier = $group['supplier'])
        @php($bag = 'supplier'.($supplier?->id ?? 'none'))
        <form method="POST" action="{{ route('stock.reorder.store') }}" class="card">
            @csrf
            <h3 class="sub-title">
                {{ $supplier?->name ?? 'No supplier set' }}
                @if ($supplier && ! $supplier->canBeOrderedFrom()) <span class="pill pill-fail">{{ \App\Models\Supplier::STATUSES[$supplier->status] ?? $supplier->status }}</span> @endif
                @if ($group['value_cents'] > 0) <span class="muted small">· about {{ \App\Models\PurchaseOrder::money($group['value_cents']) }}</span> @endif
            </h3>
            @if ($supplier) <input type="hidden" name="supplier_id" value="{{ $supplier->id }}"> @endif
            @error('items', $bag) <p class="field-error">{{ $message }}</p> @enderror
            <div class="table-scroll">
                <table class="access-table">
                    <thead><tr>@if ($supplier)<th><span class="sr-only">Order</span></th>@endif<th>Item</th><th>In stock</th><th>On order</th><th>Order</th><th>Price each</th></tr></thead>
                    <tbody>
                        @foreach ($group['rows'] as $row)
                            @php($item = $row['item'])
                            <tr>
                                @if ($supplier)
                                    <td><input type="checkbox" name="items[{{ $item->id }}][include]" value="1" aria-label="Order {{ $item->name }}" @checked($errors->getBag($bag)->any() ? old("items.{$item->id}.include") : true)></td>
                                @endif
                                <td>
                                    @can('stock.view')<a href="{{ route('stock.show', $item) }}">{{ $item->name }}</a>@else{{ $item->name }}@endcan
                                    <div class="muted small">{{ $item->sku }}</div>
                                </td>
                                <td class="nowrap"><span class="text-danger">{{ $row['on_hand'] }}</span> <span class="muted small">of {{ $item->min_level }} {{ $item->unit }}</span></td>
                                <td>{{ $row['on_order'] ?: '—' }}</td>
                                <td>
                                    @if ($supplier)
                                        <input type="number" name="items[{{ $item->id }}][quantity]" min="1" max="100000" value="{{ $errors->getBag($bag)->any() ? old("items.{$item->id}.quantity") : $row['suggested'] }}" aria-label="How many {{ $item->name }}">
                                    @else
                                        {{ $row['suggested'] }}
                                    @endif
                                </td>
                                <td class="nowrap">{{ $item->unit_price_cents !== null ? \App\Models\PurchaseOrder::money($item->unit_price_cents) : '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if (! $supplier)
                <p class="muted small">Set who these are bought from to order them from here.@can('stock.edit') Open each item and edit it.@endcan</p>
            @elseif ($supplier->canBeOrderedFrom())
                @can('purchase_orders.create')
                    <button type="submit" class="btn btn-primary">Raise a draft order</button>
                @endcan
            @else
                <p class="muted small">{{ $supplier->name }} can’t be ordered from while {{ mb_strtolower(\App\Models\Supplier::STATUSES[$supplier->status] ?? $supplier->status) }}.</p>
            @endif
        </form>
    @endforeach

    @if ($covered->isNotEmpty())
        <h3 class="sub-title">Already on order</h3>
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Item</th><th>Supplier</th><th>In stock</th><th>On order</th></tr></thead>
                <tbody>
                    @foreach ($covered as $row)
                        <tr>
                            <td>{{ $row['item']->name }} <div class="muted small">{{ $row['item']->sku }}</div></td>
                            <td>{{ $row['item']->supplier?->name ?? '—' }}</td>
                            <td class="nowrap">{{ $row['on_hand'] }} <span class="muted small">of {{ $row['item']->min_level }} {{ $row['item']->unit }}</span></td>
                            <td>{{ $row['on_order'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
