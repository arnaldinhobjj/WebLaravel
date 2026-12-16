@extends('layouts.app')

@section('title', $stocktake->reference())

@push('head')
    <script src="{{ asset('js/barcode-scan.js') }}?v={{ filemtime(public_path('js/barcode-scan.js')) }}" defer></script>
@endpush

@section('content')
    <a href="{{ route('stock.stocktakes.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Stocktakes</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $stocktake->reference() }}: {{ $stocktake->warehouse->name }}</h2>
            <p class="page-sub">
                @include('stocktakes._status') · started {{ $stocktake->created_at->format('j M Y, H:i') }} by {{ $stocktake->startedBy?->name ?? 'someone' }}
                @if ($stocktake->finished_at) · {{ $stocktake->status === 'applied' ? 'applied' : 'cancelled' }} {{ $stocktake->finished_at->format('j M Y, H:i') }} by {{ $stocktake->finishedBy?->name ?? 'someone' }} @endif
            </p>
        </div>
        @if ($stocktake->isOpen())
            @can('stock.adjust')
                <div class="page-head-actions">
                    <form method="POST" action="{{ route('stock.stocktakes.cancel', $stocktake) }}" data-confirm="Cancel this stocktake? Nothing will change.">
                        @csrf
                        <button type="submit" class="btn btn-ghost-danger">Cancel stocktake</button>
                    </form>
                </div>
            @endcan
        @endif
    </div>

    @php
        $counted = $lines->whereNotNull('counted');
        $differences = $counted->filter(fn ($line) => $line->variance() !== 0);
        $canCount = $stocktake->isOpen() && auth()->user()->can('stock.adjust');
    @endphp

    <p class="muted">{{ $counted->count() }} of {{ $lines->count() }} items counted · {{ $differences->count() }} with a difference. Leave a box empty for anything not counted; it stays as it is.</p>
    @error('counted') <p class="notice notice-warning">{{ $message }}</p> @enderror

    @if ($canCount)
        <div class="card scan-bar" data-scan="count">
            <label class="field">
                <span>Scan or type a SKU to add one to its count</span>
                <input type="text" data-scan-field autocomplete="off" autocapitalize="none" spellcheck="false" placeholder="SKU, then Enter">
            </label>
            <button type="button" class="btn" data-scan-camera>Scan with camera</button>
            <video hidden playsinline muted class="scan-video"></video>
            <p class="scan-message" data-scan-message aria-live="polite"></p>
        </div>
    @endif

    <form method="POST" action="{{ route('stock.stocktakes.update', $stocktake) }}">
        @csrf
        @method('PUT')
        <div class="card table-scroll">
            <table class="access-table stocktake-table">
                <thead><tr><th>Item</th><th>SKU</th><th class="num">Expected</th><th class="num">Counted</th><th class="num">Difference</th></tr></thead>
                <tbody>
                    @foreach ($lines as $line)
                        @php $variance = $line->variance(); $now = $currentLevels[$line->stock_item_id] ?? 0; @endphp
                        <tr @class(['has-variance' => $variance !== null && $variance !== 0])>
                            <td>
                                <a href="{{ route('stock.show', $line->item) }}">{{ $line->item->name }}</a>
                                @if ($stocktake->isOpen() && (int) $now !== $line->expected)
                                    <br><small class="muted">Now {{ $now }}: stock moved since the count started</small>
                                @endif
                            </td>
                            <td class="nowrap">{{ $line->item->sku }}</td>
                            <td class="num">{{ $line->expected }} <small class="muted">{{ $line->item->unit }}</small></td>
                            <td class="num">
                                @if ($canCount)
                                    <input type="number" name="counted[{{ $line->id }}]" min="0" step="1" inputmode="numeric" value="{{ old('counted.'.$line->id, $line->counted) }}" class="count-input" data-sku="{{ $line->item->sku }}" aria-label="Counted {{ $line->item->name }}">
                                    @error('counted.'.$line->id) <p class="field-error">{{ $message }}</p> @enderror
                                @else
                                    {{ $line->counted ?? '—' }}
                                @endif
                            </td>
                            <td class="num">
                                @if ($variance === null)
                                    <span class="muted">—</span>
                                @elseif ($variance === 0)
                                    <span class="muted">0</span>
                                @else
                                    <strong @class(['variance-down' => $variance < 0, 'variance-up' => $variance > 0])>{{ $variance > 0 ? '+' : '−' }}{{ abs($variance) }}</strong>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if ($canCount)
            <div class="form-actions">
                <button type="submit" class="btn">Save counts</button>
                <button type="submit" name="then" value="apply" class="btn btn-primary" data-confirm-click="Set the stock in {{ $stocktake->warehouse->name }} to what was counted? Empty boxes are left alone.">Save and apply</button>
            </div>
        @endif
    </form>
@endsection
