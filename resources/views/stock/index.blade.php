@extends('layouts.app')

@section('title', 'Stock')

@php
    $link = fn (array $changes) => route('stock.index', array_filter(array_merge(['tab' => $tab === 'all' ? null : $tab] + $filters, $changes), fn ($v) => $v !== null && $v !== ''));
@endphp

@push('head')
    <script src="{{ asset('js/barcode-scan.js') }}?v={{ filemtime(public_path('js/barcode-scan.js')) }}" defer></script>
@endpush

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Stock <x-icon name="cube" :size="26" class="title-icon" /></h2>
            <p class="page-sub">
                What’s kept in the warehouses and how many are left.
                @if ($counts['low'] > 0) <strong class="text-danger">{{ $counts['low'] }} {{ str('item')->plural($counts['low']) }} below minimum.</strong>@endif
            </p>
        </div>
        <div class="page-head-actions">
            <a href="{{ route('stock.warehouses.index') }}" class="btn"><x-icon name="building" :size="16" /> Warehouses</a>
            <a href="{{ route('stock.stocktakes.index') }}" class="btn"><x-icon name="check" :size="16" /> Stocktakes</a>
            <a href="{{ route('stock.reorder.index') }}" class="btn"><x-icon name="package" :size="16" /> Reorder</a>
            <a href="{{ route('stock.batches.expiring') }}" class="btn"><x-icon name="clock" :size="16" /> Expiring</a>
            <a href="{{ route('stock.labels') }}" class="btn">Shelf labels</a>
            <a href="{{ route('stock.export', array_filter($filters)) }}" class="btn"><x-icon name="download" :size="16" /> Export CSV</a>
            @can('stock.create')
                <a href="{{ route('stock.create') }}" class="btn btn-primary"><x-icon name="plus" :size="16" /> New item</a>
            @endcan
        </div>
    </div>

    <nav class="tabs" aria-label="Stock">
        @foreach (\App\Http\Controllers\StockController::TABS as $key => $label)
            <a href="{{ $link(['tab' => $key === 'all' ? null : $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>
                {{ $label }} <span class="tab-count">{{ $counts[$key] }}</span>
            </a>
        @endforeach
    </nav>

    <form method="GET" action="{{ route('stock.index') }}" class="filters" data-auto-submit>
        @if ($tab !== 'all') <input type="hidden" name="tab" value="{{ $tab }}"> @endif
        <label class="field-inline directory-search">
            <span class="sr-only">Search stock</span>
            <x-icon name="search" :size="16" />
            <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Item or SKU" autocomplete="off">
        </label>
        <span class="scan-inline" data-scan="lookup">
            <input type="hidden" data-scan-field>
            <button type="button" class="btn" data-scan-camera>Scan with camera</button>
            <video hidden playsinline muted class="scan-video"></video>
            <span class="scan-message" data-scan-message aria-live="polite"></span>
        </span>
        <label class="field-inline">
            <span>Warehouse</span>
            <select name="warehouse">
                <option value="">All</option>
                @foreach ($warehouses as $choice)
                    <option value="{{ $choice->id }}" @selected($filters['warehouse'] === (string) $choice->id)>{{ $choice->name }}</option>
                @endforeach
            </select>
        </label>
        <noscript><button type="submit" class="btn">Search</button></noscript>
    </form>

    @if ($warehouses->isEmpty())
        <div class="empty-state">
            <x-icon name="building" :size="28" />
            <p><strong>No warehouses yet.</strong></p>
            @can('stock.edit') <p><a href="{{ route('stock.warehouses.index') }}">Add the first warehouse</a> before recording stock.</p> @endcan
        </div>
    @elseif ($items->isEmpty())
        <div class="empty-state">
            <x-icon name="cube" :size="28" />
            <p><strong>{{ $tab === 'low' ? 'Nothing is below its minimum.' : 'No items here.' }}</strong></p>
        </div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Item</th><th>SKU</th><th class="num">{{ $filters['warehouse'] === '' ? 'On hand' : 'In this warehouse' }}</th><th class="num">Minimum</th><th>Supplier</th></tr></thead>
                <tbody>
                    @foreach ($items as $item)
                        @php $low = $item->min_level > 0 && (int) $item->on_hand < $item->min_level; @endphp
                        <tr>
                            <td><a href="{{ route('stock.show', $item) }}"><strong>{{ $item->name }}</strong></a></td>
                            <td class="nowrap">{{ $item->sku }}</td>
                            <td class="num nowrap">
                                {{ (int) $item->on_hand }} <span class="muted small">{{ $item->unit }}</span>
                                @if ($low && $filters['warehouse'] === '') <span class="pill pill-fail">Low</span> @endif
                            </td>
                            <td class="num">{{ $item->min_level ?: '—' }}</td>
                            <td>{{ $item->supplier?->name ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $items->links() }}
    @endif
@endsection
