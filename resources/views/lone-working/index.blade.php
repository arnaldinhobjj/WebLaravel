@extends('layouts.app')

@section('title', 'Lone working')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Lone working <x-icon name="alert-triangle" :size="26" class="title-icon" /></h2>
            <p class="page-sub">Working on your own? Say where and until when, check in regularly, and finish when you are done. If you miss a check-in, someone will come and look for you.</p>
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            @if ($responding && $sosAlerts->isNotEmpty())
                <h3 class="sub-title">SOS alerts</h3>
                @foreach ($sosAlerts as $alert)
                    <div class="card sos-alert" id="sos-{{ $alert->id }}">
                        <p><span class="pill pill-fail">SOS</span> <strong>{{ $alert->user->name }}</strong> · {{ $alert->raised_at->format('D j M, H:i') }}</p>
                        <p>{{ $alert->whereabouts() }}@if ($alert->accuracy_metres) <span class="muted">(within about {{ $alert->accuracy_metres }} m)</span>@endif
                            @if ($alert->mapUrl()) · <a href="{{ $alert->mapUrl() }}" target="_blank" rel="noopener noreferrer">Open map</a>@endif
                            @if ($alert->session?->phone) · <a href="tel:{{ $alert->session->phone }}">Call {{ $alert->session->phone }}</a>@endif
                        </p>
                        @if ($alert->acknowledgedBy)
                            <p class="muted">{{ $alert->acknowledgedBy->name }} is dealing with it (since {{ $alert->acknowledged_at->format('H:i') }}).</p>
                        @else
                            <form method="POST" action="{{ route('sos.acknowledge', $alert) }}">
                                @csrf
                                <button type="submit" class="btn btn-danger">I’m dealing with it</button>
                            </form>
                        @endif
                        @if ($alert->user_id !== auth()->id())
                            <form method="POST" action="{{ route('sos.resolve', $alert) }}" class="inline-add">
                                @csrf
                                <input type="text" name="note" maxlength="200" required placeholder="How it ended" aria-label="How {{ $alert->user->name }}’s SOS ended">
                                <button type="submit" class="btn btn-sm">Close</button>
                            </form>
                        @endif
                    </div>
                @endforeach
                @error('note') <p class="field-error">{{ $message }}</p> @enderror
            @endif

            @if ($mySos)
                <div class="card sos-alert">
                    <h3 class="sub-title">Your SOS was sent at {{ $mySos->raised_at->format('H:i') }}</h3>
                    <p>@if ($mySos->acknowledgedBy){{ $mySos->acknowledgedBy->name }} is dealing with it.@else Whoever is on call and the lone working monitors have been alerted.@endif
                        @if ($onCall = \App\Models\OnCallWeek::current()) If you can, ring {{ $onCall->user?->name }}@if ($onCall->phone) on <a href="tel:{{ $onCall->phone }}">{{ $onCall->phone }}</a>@endif.@endif</p>
                    <form method="POST" action="{{ route('sos.resolve', $mySos) }}">
                        @csrf
                        <button type="submit" class="btn">I’m OK now – cancel the SOS</button>
                    </form>
                </div>
            @else
                <form method="POST" action="{{ route('sos.store') }}" class="card sos-card" data-geo-form data-confirm="Send an SOS? Whoever is on call and the lone working monitors are alerted at once.">
                    @csrf
                    <input type="hidden" name="latitude">
                    <input type="hidden" name="longitude">
                    <input type="hidden" name="accuracy">
                    <button type="submit" class="btn btn-sos">SOS – I need help</button>
                    <p class="muted small">Alerts whoever is on call and the lone working monitors, with your location if your phone shares it. In an emergency, ring 999 first.</p>
                </form>
            @endif

            @if ($mine)
                <div @class(['card', 'lone-session', 'is-overdue' => $mine->isOverdue()])>
                    <h3 class="sub-title">You are working alone</h3>
                    <p><strong>{{ $mine->location }}</strong>@if ($mine->activity) · {{ $mine->activity }}@endif</p>
                    <p class="muted">Started {{ $mine->started_at->format('H:i') }} · finishing {{ $mine->expected_end_at->format('H:i') }} · last check-in {{ $mine->last_check_in_at->format('H:i') }}</p>
                    <p>
                        @if ($mine->isOverdue())
                            <span class="pill pill-fail">Check-in overdue since {{ $mine->nextCheckInDue()->format('H:i') }}</span>
                        @else
                            Next check-in by <strong>{{ $mine->nextCheckInDue()->format('H:i') }}</strong>
                        @endif
                    </p>
                    <div class="row-actions">
                        <form method="POST" action="{{ route('lone-working.check-in', $mine) }}" data-geo-form>
                            @csrf
                            <input type="hidden" name="latitude"><input type="hidden" name="longitude"><input type="hidden" name="accuracy">
                            <button type="submit" class="btn btn-primary">I’m OK – check in</button>
                        </form>
                        <form method="POST" action="{{ route('lone-working.finish', $mine) }}">
                            @csrf
                            <button type="submit" class="btn">I’ve finished</button>
                        </form>
                    </div>
                </div>
            @elseif (auth()->user()->can('lone_working.create'))
                <form method="POST" action="{{ route('lone-working.start') }}" class="card" data-geo-form>
                    @csrf
                    <input type="hidden" name="latitude"><input type="hidden" name="longitude"><input type="hidden" name="accuracy">
                    <h3 class="sub-title">Start working alone</h3>
                    <div class="field-row field-row-2">
                        <label class="field">
                            <span>Where</span>
                            <input type="text" name="location" maxlength="120" required value="{{ old('location') }}" placeholder="e.g. Plant room, Building C" @error('location') aria-invalid="true" @enderror>
                            @error('location') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Doing what <small class="muted">(optional)</small></span>
                            <input type="text" name="activity" maxlength="160" value="{{ old('activity') }}" placeholder="e.g. Filter change on AHU 2">
                        </label>
                        <label class="field">
                            <span>Finishing at</span>
                            <input type="time" name="finish_at" required value="{{ old('finish_at', now()->addHours(2)->format('H:00')) }}" @error('finish_at') aria-invalid="true" @enderror>
                            @error('finish_at') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Check in every</span>
                            <select name="check_every_minutes">
                                @foreach (\App\Models\LoneWorkSession::CHECK_INTERVALS as $minutes)
                                    <option value="{{ $minutes }}" @selected((int) old('check_every_minutes', 60) === $minutes)>{{ $minutes < 60 ? $minutes.' minutes' : ($minutes / 60).' '.str('hour')->plural($minutes / 60) }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="field">
                            <span>Phone to reach you <small class="muted">(optional)</small></span>
                            <input type="tel" name="phone" maxlength="30" value="{{ old('phone') }}">
                        </label>
                    </div>
                    <button type="submit" class="btn btn-primary">Start</button>
                </form>
            @endif

            @if ($monitoring)
                <h3 class="sub-title">Working alone now</h3>
                @if ($active->isEmpty())
                    <p class="muted">Nobody is working alone right now.</p>
                @else
                    <div class="card table-scroll">
                        <table class="access-table">
                            <thead><tr><th>Who</th><th>Where</th><th>Check-in due</th><th></th></tr></thead>
                            <tbody>
                                @foreach ($active as $session)
                                    <tr id="session-{{ $session->id }}">
                                        <td class="nowrap"><strong>{{ $session->user->name }}</strong>@if ($session->phone)<br><small class="muted">{{ $session->phone }}</small>@endif</td>
                                        <td class="wide-cell">{{ $session->location }}@if ($session->activity)<br><small class="muted">{{ $session->activity }}</small>@endif</td>
                                        <td class="nowrap">
                                            @if ($session->isOverdue())
                                                <span class="pill pill-fail">Overdue since {{ $session->nextCheckInDue()->format('H:i') }}</span>
                                            @else
                                                {{ $session->nextCheckInDue()->format('H:i') }}
                                            @endif
                                            <br><small class="muted">finishing {{ $session->expected_end_at->format('H:i') }}</small>
                                            <br><small class="muted">last check-in {{ $session->last_check_in_at->format('H:i') }}@if ($session->checkInMapUrl()) · <a href="{{ $session->checkInMapUrl() }}" target="_blank" rel="noopener noreferrer">where</a>@endif</small>
                                        </td>
                                        <td class="nowrap">
                                            @if ($session->user_id !== auth()->id())
                                                <form method="POST" action="{{ route('lone-working.finish', $session) }}" class="inline-add">
                                                    @csrf
                                                    <input type="text" name="note" maxlength="200" required placeholder="How you checked" aria-label="How you checked {{ $session->user->name }} is safe">
                                                    <button type="submit" class="btn btn-sm">Mark safe</button>
                                                </form>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @error('note') <p class="field-error">{{ $message }}</p> @enderror
                @endif
            @endif

            <h3 class="sub-title">Recently finished</h3>
            @if ($recent->isEmpty())
                <p class="muted">Nothing yet.</p>
            @else
                <div class="card">
                    <ul class="plain-list">
                        @foreach ($recent as $session)
                            <li>
                                <strong>{{ $session->started_at->format('D j M, H:i') }}–{{ $session->ended_at->format('H:i') }}</strong> · {{ $session->user->name }} · {{ $session->location }}
                                @if ($session->ended_by_id && $session->ended_by_id !== $session->user_id)
                                    <span class="muted">· marked safe by {{ $session->endedBy?->name }}: {{ $session->end_note }}</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>
    </div>
@endsection
