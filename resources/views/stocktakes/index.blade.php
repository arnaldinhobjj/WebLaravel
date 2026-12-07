@extends('layouts.app')

@section('title', 'Stocktakes')

@section('content')
    <a href="{{ route('stock.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Stock</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">Stocktakes <x-icon name="check" :size="26" class="title-icon" /></h2>
            <p class="page-sub">Count everything in a warehouse, check the differences, then apply them as count movements.</p>
        </div>
    </div>

    @can('stock.adjust')
        <form method="POST" action="{{ route('stock.stocktakes.store') }}" class="card filters">
            @csrf
            <label class="field-inline">
                <span>Count</span>
                <select name="warehouse_id" required>
                    @foreach ($warehouses as $warehouse)
                        <option value="{{ $warehouse->id }}" @selected((string) old('warehouse_id') === (string) $warehouse->id)>{{ $warehouse->name }} ({{ $warehouse->code }})</option>
                    @endforeach
                </select>
            </label>
            <button type="submit" class="btn btn-primary"><x-icon name="plus" :size="16" /> Start a stocktake</button>
            @error('warehouse_id') <p class="field-error">{{ $message }}</p> @enderror
        </form>
    @endcan

    @if ($stocktakes->isEmpty())
        <div class="empty-state">
            <x-icon name="check" :size="28" />
            <p><strong>No stocktakes yet.</strong></p>
        </div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Stocktake</th><th>Warehouse</th><th>Status</th><th class="num">Counted</th><th>Started</th><th>Finished</th></tr></thead>
                <tbody>
                    @foreach ($stocktakes as $stocktake)
                        <tr>
                            <td><a href="{{ route('stock.stocktakes.show', $stocktake) }}"><strong>#{{ $stocktake->id }}</strong></a></td>
                            <td>{{ $stocktake->warehouse->name }}</td>
                            <td>@include('stocktakes._status')</td>
                            <td class="num">{{ $stocktake->counted_count }} of {{ $stocktake->lines_count }}</td>
                            <td class="nowrap">{{ $stocktake->created_at->format('j M Y') }} · {{ $stocktake->startedBy?->name ?? '—' }}</td>
                            <td class="nowrap">{{ $stocktake->finished_at ? $stocktake->finished_at->format('j M Y').' · '.($stocktake->finishedBy?->name ?? '—') : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $stocktakes->links() }}
    @endif
@endsection
