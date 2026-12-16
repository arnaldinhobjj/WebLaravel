@extends('layouts.app')

@section('title', "Desk {$desk->code}")

@section('content')
<div @class(['desk-qr-page' => $qr])>
    <div class="page-head">
        <div>
            <h2 class="section-title">Desk {{ $desk->code }}</h2>
            <p class="page-sub">{{ collect([$desk->building?->name, $desk->area, $desk->features])->filter()->implode(' · ') }}</p>
        </div>
        <div class="page-head-actions">
            <a href="{{ route('desks.index') }}" class="btn">All desks</a>
        </div>
    </div>
    @error('date') <p class="notice notice-warning">{{ $message }}</p> @enderror

    <div class="card desk-here">
        @if ($desk->out_of_use)
            <p><span class="pill status-closed">Out of use</span></p>
        @elseif ($booking && $booking->user_id === auth()->id())
            @if ($booking->checked_in_at)
                <p><strong>You’re checked in</strong> since {{ $booking->checked_in_at->format('H:i') }}.</p>
            @else
                <p>This is your desk today.@if ($releaseAt) Check in by {{ $releaseAt }} or it’s freed for others.@endif</p>
                <form method="POST" action="{{ route('desks.check-in', $booking) }}">
                    @csrf
                    <button type="submit" class="btn btn-primary">Check in</button>
                </form>
            @endif
        @elseif ($booking)
            <p>Booked today by <strong>{{ $booking->user->name }}</strong>.</p>
            @if ($mineElsewhere)
                <p class="muted">Your desk today is <a href="{{ route('desks.here', $mineElsewhere->desk) }}">{{ $mineElsewhere->desk->code }}</a>.</p>
            @endif
        @elseif ($mineElsewhere)
            <p>Free today. You’ve booked <a href="{{ route('desks.here', $mineElsewhere->desk) }}">{{ $mineElsewhere->desk->code }}</a>: cancel that first to sit here.</p>
        @elseif (auth()->user()->can('desks.book') && ! today()->isWeekend())
            <p>Free today.</p>
            <form method="POST" action="{{ route('desks.book', $desk) }}">
                @csrf
                <input type="hidden" name="date" value="{{ today()->toDateString() }}">
                <input type="hidden" name="here" value="1">
                <button type="submit" class="btn btn-primary">Book and check in</button>
            </form>
        @else
            <p>Free today.</p>
        @endif
    </div>

    @if ($qr)
        <div class="card desk-qr">
            <h3 class="sub-title">QR code for this desk</h3>
            <p class="muted small">Print it and stick it on the desk. Scanning it opens this page to check in.</p>
            <figure class="desk-qr-label">
                {!! $qr !!}
                <figcaption>Desk {{ $desk->code }} · scan to check in</figcaption>
            </figure>
            <p><button type="button" class="btn" onclick="window.print()">Print</button></p>
        </div>
    @endif
</div>
@endsection
