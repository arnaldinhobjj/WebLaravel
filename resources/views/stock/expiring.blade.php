@extends('layouts.app')

@section('title', 'Expiring stock')

@section('content')
    <a href="{{ route('stock.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Stock</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">Expiring stock</h2>
            <p class="page-sub">Batches that have expired or expire in the next {{ \App\Models\StockBatch::EXPIRING_DAYS }} days. Use them first, or dispose of them from the item’s page.</p>
        </div>
    </div>

    @if ($warehouses->count() > 1)
        <form method="GET" action="{{ route('stock.batches.expiring') }}" class="filters" data-auto-submit>
            <label class="field">
                <span>Warehouse</span>
                <select name="warehouse">
                    <option value="">All warehouses</option>
                    @foreach ($warehouses as $choice)
                        <option value="{{ $choice->id }}" @selected($warehouse?->id === $choice->id)>{{ $choice->name }}</option>
                    @endforeach
                </select>
            </label>
        </form>
    @endif

    @if ($batches->isEmpty())
        <div class="empty-state"><p><strong>Nothing is expiring.</strong></p></div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Item</th><th>Lot</th><th>Warehouse</th><th>Expires</th><th class="num">Left</th></tr></thead>
                <tbody>
                    @foreach ($batches as $batch)
                        <tr>
                            <td><a href="{{ route('stock.show', $batch->item) }}">{{ $batch->item->name }}</a> <div class="muted small">{{ $batch->item->sku }}</div></td>
                            <td>{{ $batch->lot_number }}</td>
                            <td>{{ $batch->warehouse->name }}</td>
                            <td class="nowrap">
                                {{ $batch->expires_on->format('j M Y') }}
                                @if ($batch->isExpired()) <div class="due-badge is-overdue">expired</div> @else <div class="due-badge is-due-today">{{ $batch->daysLeft() === 0 ? 'expires today' : 'in '.$batch->daysLeft().' '.str('day')->plural($batch->daysLeft()) }}</div> @endif
                            </td>
                            <td class="num">{{ $batch->quantity }} {{ $batch->item->unit }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
