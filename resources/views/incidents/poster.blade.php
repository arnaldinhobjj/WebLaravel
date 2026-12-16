@extends('layouts.app')

@section('title', "Poster: {$point->name}")

@section('content')
    <div class="no-print">
        <a href="{{ route('incidents.posters') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> QR posters</a>
        <p><button type="button" class="btn btn-primary" onclick="window.print()">Print</button></p>
    </div>

    <div class="card report-poster">
        <h2>Seen a near miss or a hazard?</h2>
        <p class="report-poster-lead">Scan to tell the safety team. You don’t need to sign in or give your name.</p>
        <div class="report-poster-qr">{!! $qr !!}</div>
        <p class="report-poster-where">{{ $point->name }}</p>
        <p class="muted small report-poster-link">{{ $point->link() }}</p>
    </div>
@endsection
