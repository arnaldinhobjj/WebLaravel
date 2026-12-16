@extends('layouts.app')

@section('title', 'QR labels')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">QR labels</h2>
            <p class="page-sub">Print labels to stick on equipment. Scanning one with a phone opens the item, or reports a fault with it.</p>
        </div>
    </div>

    <ul class="card plain-list">
        @foreach ($types as $type => $label)
            <li><a href="{{ route('qr.labels.show', $type) }}">{{ $label }}</a></li>
        @endforeach
    </ul>
@endsection
