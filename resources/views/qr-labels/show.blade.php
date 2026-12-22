@extends('layouts.app')

@section('title', "QR labels: {$label}")

@section('content')
    <div class="page-head no-print">
        <div>
            <h2 class="section-title">QR labels: {{ $label }}</h2>
            <p class="page-sub">{{ $items->total() }} {{ str('label')->plural($items->total()) }}. Print on A4 sticker sheets, then stick each on its item.@if ($items->hasPages()) Showing {{ $items->firstItem() }}–{{ $items->lastItem() }}: print each page in turn.@endif</p>
        </div>
        <div class="page-head-actions">
            <a href="{{ route('qr.labels.index') }}" class="btn">All registers</a>
            <button type="button" class="btn btn-primary" onclick="window.print()">Print</button>
        </div>
    </div>

    @if ($items->isEmpty())
        <p class="card muted">Nothing in this register yet.</p>
    @else
        <ul class="qr-labels">
            @foreach ($items as $item)
                <li class="qr-label">
                    {!! \App\Support\QrCode::svg(\App\Support\QrLabels::scanUrl($type, $item), 120) !!}
                    <div>
                        <strong>{{ $item->getAttribute(\App\Support\QrLabels::TYPES[$type]['code']) }}</strong>
                        <span>{{ $item->getAttribute(\App\Support\QrLabels::TYPES[$type]['name']) }}</span>
                        <small>Scan to view or report a fault</small>
                    </div>
                </li>
            @endforeach
        </ul>
        <div class="no-print">{{ $items->links() }}</div>
    @endif
@endsection
