@extends('layouts.app')

@section('title', 'Shelf labels')

@section('content')
    <div class="page-head no-print">
        <div>
            <h2 class="section-title">Shelf labels</h2>
            <p class="page-sub">Each item’s SKU as a QR code. Stick them on shelves or bins, then scan them during a stocktake.@if ($items->hasPages()) Showing {{ $items->firstItem() }}–{{ $items->lastItem() }} of {{ $items->total() }}: print each page in turn.@endif</p>
        </div>
        <div class="page-head-actions">
            <a href="{{ route('stock.index') }}" class="btn">Stock</a>
            <button type="button" class="btn btn-primary" onclick="window.print()">Print</button>
        </div>
    </div>

    @if ($items->isEmpty())
        <p class="card muted">No stock items yet.</p>
    @else
        <ul class="qr-labels">
            @foreach ($items as $item)
                <li class="qr-label">
                    {!! \App\Support\QrCode::svg($item->sku, 120) !!}
                    <div>
                        <strong>{{ $item->sku }}</strong>
                        <span>{{ $item->name }}</span>
                        <small>Per {{ $item->unit }}</small>
                    </div>
                </li>
            @endforeach
        </ul>
        <div class="no-print">{{ $items->links() }}</div>
    @endif
@endsection
