@extends('layouts.app')

@section('title', 'Desks')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Desks <x-icon name="key" :size="26" class="title-icon" /></h2>
            <p class="page-sub">Book a hot desk for the day, up to {{ \App\Models\Desk::BOOK_AHEAD_DAYS }} days ahead. One desk per person per day.@if ($releaseAt) Check in when you arrive: desks nobody has checked in to by {{ $releaseAt }} are freed.@endif</p>
        </div>
        <div class="page-head-actions">
            <a href="{{ route('floor-plans.index') }}" class="btn">Book from a floor plan</a>
        </div>
    </div>

    <nav class="tabs desk-days" aria-label="Day">
        @foreach ($days as $option)
            <a href="{{ route('desks.index', ['date' => $option->toDateString()]) }}" @class(['tab', 'is-active' => $option->isSameDay($day)]) @if ($option->isSameDay($day)) aria-current="page" @endif>
                {{ $option->isToday() ? 'Today' : $option->format('D j') }}
            </a>
        @endforeach
    </nav>
    @error('date') <p class="notice notice-warning">{{ $message }}</p> @enderror

    <div class="ticket-layout">
        <div>
            <h3 class="sub-title">{{ $day->format('l j F') }} · {{ $desks->where('out_of_use', false)->count() - $bookings->count() }} free</h3>
            @if ($desks->isEmpty())
                <div class="empty-state"><p><strong>No desks set up yet.</strong></p></div>
            @else
                <div class="desk-grid">
                    @foreach ($desks as $desk)
                        @php $booking = $bookings->get($desk->id); @endphp
                        <div @class(['card', 'desk', 'is-free' => ! $booking && ! $desk->out_of_use, 'is-mine' => $booking?->user_id === auth()->id(), 'is-off' => $desk->out_of_use]) id="desk-{{ $desk->id }}">
                            <strong>{{ $desk->code }}</strong>
                            <small class="muted">{{ collect([$desk->building?->name, $desk->area])->filter()->implode(' · ') ?: ' ' }}</small>
                            @if ($desk->features) <small>{{ $desk->features }}</small> @endif
                            <div class="desk-state">
                                @if ($desk->out_of_use)
                                    <span class="pill status-closed">Out of use</span>
                                @elseif ($booking)
                                    <span>{{ $booking->user_id === auth()->id() ? 'Yours' : $booking->user->name }}@if ($booking->checked_in_at) <span class="muted small" title="Checked in {{ $booking->checked_in_at->format('H:i') }}">· in</span>@endif</span>
                                    @if ($booking->user_id === auth()->id() && $booking->canCheckIn())
                                        <form method="POST" action="{{ route('desks.check-in', $booking) }}">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-primary">Check in</button>
                                        </form>
                                    @endif
                                    @if ($booking->user_id === auth()->id() || auth()->user()->can('desks.edit'))
                                        <form method="POST" action="{{ route('desks.cancel', $booking) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="link-btn small">Cancel</button>
                                        </form>
                                    @endif
                                @elseif (auth()->user()->can('desks.book'))
                                    <form method="POST" action="{{ route('desks.book', $desk) }}">
                                        @csrf
                                        <input type="hidden" name="date" value="{{ $day->toDateString() }}">
                                        <button type="submit" class="btn btn-sm btn-primary">Book</button>
                                    </form>
                                @else
                                    <span class="muted">Free</span>
                                @endif
                            </div>
                            @can('desks.edit')
                                <a href="{{ route('desks.here', $desk) }}" class="link-btn small muted">QR</a>
                                <form method="POST" action="{{ route('desks.toggle', $desk) }}" @if (! $desk->out_of_use) data-confirm="Take {{ $desk->code }} out of use? Its bookings from today will be cancelled." @endif>
                                    @csrf
                                    <button type="submit" class="link-btn small muted">{{ $desk->out_of_use ? 'Back in use' : 'Out of use' }}</button>
                                </form>
                            @endcan
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        <aside class="ticket-sidebar">
            <div class="card">
                <h3 class="sub-title">Your bookings</h3>
                @if ($mine->isEmpty())
                    <p class="muted">None coming up.</p>
                @else
                    <ul class="plain-list">
                        @foreach ($mine as $booking)
                            <li>
                                <a href="{{ route('desks.index', ['date' => $booking->booked_on->toDateString()]) }}">{{ $booking->booked_on->isToday() ? 'Today' : $booking->booked_on->format('D j M') }}</a> · {{ $booking->desk->code }}
                                @if ($booking->checked_in_at)
                                    <span class="muted small">· checked in {{ $booking->checked_in_at->format('H:i') }}</span>
                                @elseif ($booking->canCheckIn())
                                    <form method="POST" action="{{ route('desks.check-in', $booking) }}" class="desk-checkin-form">
                                        @csrf
                                        <button type="submit" class="link-btn small">Check in</button>
                                    </form>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
            @can('desks.edit')
                <form method="POST" action="{{ route('desks.release') }}" class="card">
                    @csrf
                    @method('PUT')
                    <h3 class="sub-title">No-shows</h3>
                    <label class="field">
                        <span>Free booked desks nobody has checked in to by</span>
                        <select name="release_at">
                            <option value="">Never: keep them all day</option>
                            @foreach (\App\Support\DeskRelease::TIMES as $time)
                                <option value="{{ $time }}" @selected($releaseAt === $time)>{{ $time }}</option>
                            @endforeach
                        </select>
                    </label>
                    <p class="muted small">People check in on this page, or by scanning the QR code on the desk (open a desk’s “QR” link to print it). They get a bell message when their desk is freed.</p>
                    <button type="submit" class="btn">Save</button>
                </form>
                <form method="POST" action="{{ route('desks.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Add a desk</h3>
                    <label class="field">
                        <span>Code</span>
                        <input type="text" name="code" maxlength="20" required value="{{ old('code') }}" placeholder="e.g. C1-05" @error('code') aria-invalid="true" @enderror>
                        @error('code') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Building</span>
                        <select name="building_id">
                            <option value="">Not in a building</option>
                            @foreach ($buildings as $building)
                                <option value="{{ $building->id }}">{{ $building->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="field">
                        <span>Area <small class="muted">(optional)</small></span>
                        <input type="text" name="area" maxlength="60" placeholder="e.g. First floor, by the windows">
                    </label>
                    <label class="field">
                        <span>Has <small class="muted">(optional)</small></span>
                        <input type="text" name="features" maxlength="120" placeholder="e.g. Two monitors, standing desk">
                    </label>
                    <button type="submit" class="btn btn-primary">Add desk</button>
                </form>
            @endcan
        </aside>
    </div>
@endsection
