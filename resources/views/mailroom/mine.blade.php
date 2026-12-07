@extends('layouts.app')

@section('title', 'My post')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">My post <x-icon name="package" :size="26" class="title-icon" /></h2>
            <p class="page-sub">Parcels and letters that arrived at reception for you. Collect them from reception; someone else can collect for you if you tell reception.</p>
        </div>
    </div>

    <h3 class="sub-title">Waiting for you</h3>
    @if ($waiting->isEmpty())
        <div class="empty-state">
            <x-icon name="package" :size="28" />
            <p><strong>Nothing waiting for you.</strong></p>
        </div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>What</th><th>Shelf</th><th>Arrived</th></tr></thead>
                <tbody>
                    @foreach ($waiting as $parcel)
                        <tr>
                            <td>{{ $parcel->label() }} @if ($parcel->tracking) <span class="muted small">· {{ $parcel->tracking }}</span> @endif</td>
                            <td class="nowrap">{{ $parcel->shelf ?? '—' }}</td>
                            <td class="nowrap">{{ $parcel->received_at->format('D j M, H:i') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($collected->isNotEmpty())
        <h3 class="sub-title">Collected</h3>
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>What</th><th>Arrived</th><th>Collected</th></tr></thead>
                <tbody>
                    @foreach ($collected as $parcel)
                        <tr>
                            <td>{{ $parcel->label() }}</td>
                            <td class="nowrap">{{ $parcel->received_at->format('j M') }}</td>
                            <td class="nowrap">{{ $parcel->collected_at->format('j M, H:i') }} <span class="muted small">by {{ $parcel->collected_by }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
