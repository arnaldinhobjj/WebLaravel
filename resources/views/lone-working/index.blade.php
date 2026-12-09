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
                        <form method="POST" action="{{ route('lone-working.check-in', $mine) }}">
                            @csrf
                            <button type="submit" class="btn btn-primary">I’m OK – check in</button>
                        </form>
                        <form method="POST" action="{{ route('lone-working.finish', $mine) }}">
                            @csrf
                            <button type="submit" class="btn">I’ve finished</button>
                        </form>
                    </div>
                </div>
            @elseif (auth()->user()->can('lone_working.create'))
                <form method="POST" action="{{ route('lone-working.start') }}" class="card">
                    @csrf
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
