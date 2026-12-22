<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="referrer" content="no-referrer">
    <meta http-equiv="refresh" content="60">
    <title>{{ $room->name }} · Fort Vale</title>
    <meta name="color-scheme" content="light dark">
    <link rel="stylesheet" href="{{ asset('css/fortvale.css') }}?v={{ filemtime(public_path('css/fortvale.css')) }}">
</head>
<body @class(['room-display', 'is-busy' => $current, 'is-free' => ! $current])>
<main class="room-display-main">
    <header>
        <h1>{{ $room->name }}</h1>
        <p>{{ collect([$room->building?->name, $room->capacity ? $room->capacity.' seats' : null])->filter()->implode(' · ') }}</p>
    </header>

    <section class="room-display-now" aria-live="polite">
        @if ($current)
            <p class="room-display-state">Busy</p>
            <p class="room-display-title">{{ $room->display_hides_titles ? 'Booked' : $current->title }}</p>
            <p>Until {{ $busyUntil->format('H:i') }}</p>
        @else
            <p class="room-display-state">Free</p>
            <p>{{ $upcoming->isNotEmpty() ? 'Until '.$upcoming->first()->starts_at->format('H:i') : 'For the rest of the day' }}</p>
        @endif
    </section>

    <section class="room-display-next">
        <h2>Later today</h2>
        @if ($upcoming->isEmpty())
            <p>Nothing else booked.</p>
        @else
            <ul>
                @foreach ($upcoming as $booking)
                    <li><span>{{ $booking->starts_at->format('H:i') }}–{{ $booking->ends_at->isSameDay($booking->starts_at) ? $booking->ends_at->format('H:i') : $booking->ends_at->format('j M H:i') }}</span> {{ $room->display_hides_titles ? 'Booked' : $booking->title }}</li>
                @endforeach
            </ul>
        @endif
    </section>

    <footer>{{ now()->format('l j F · H:i') }} · Book in Fort Vale</footer>
</main>
</body>
</html>
