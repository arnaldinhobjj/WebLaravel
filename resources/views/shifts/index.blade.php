@extends('layouts.app')

@section('title', 'Shifts')

@php
    $weekEnd = $weekStart->copy()->addDays(6);
    $weekLabel = $weekStart->isSameMonth($weekEnd) ? $weekStart->format('j').'–'.$weekEnd->format('j M Y') : $weekStart->format('j M').' – '.$weekEnd->format('j M Y');
    $canEdit = $me->can('shifts.edit');
    $link = fn (array $changes) => route('shifts.index', array_filter(array_merge(['week' => $weekStart->toDateString(), 'mine' => $mine ? 1 : null], $changes)));
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Shifts <x-icon name="clock" :size="26" class="title-icon" /></h2>
            <p class="page-sub">Who works when, and where. Week of {{ $weekLabel }}.</p>
        </div>
        <div class="page-head-actions">
            <nav class="week-nav" aria-label="Week">
                <a href="{{ $link(['week' => $weekStart->copy()->subWeek()->toDateString()]) }}" class="btn" aria-label="Previous week"><x-icon name="arrow-left" :size="16" /></a>
                <a href="{{ $link(['week' => null]) }}" class="btn">This week</a>
                <a href="{{ $link(['week' => $weekStart->copy()->addWeek()->toDateString()]) }}" class="btn" aria-label="Next week"><x-icon name="chevron-right" :size="16" /></a>
            </nav>
            <a href="{{ $link(['mine' => $mine ? null : 1]) }}" @class(['view-chip', 'is-active' => $mine]) @if ($mine) aria-current="page" @endif><x-icon name="user" :size="14" /> Only my shifts</a>
        </div>
    </div>

    <section class="on-shift" aria-label="On shift now">
        <h3 class="sub-title">On shift now</h3>
        @forelse ($onShiftNow as $shift)
            <span class="on-shift-person">
                <span class="avatar-initials avatar-sm" aria-hidden="true">{{ $shift->user->initials() }}</span>
                <a href="{{ route('directory.show', $shift->user) }}">{{ $shift->user->name }}</a>
                <span class="muted small">{{ $shift->position ? $shift->position.' · ' : '' }}until {{ $shift->ends_at->format('H:i') }}</span>
            </span>
        @empty
            <span class="muted">Nobody right now.</span>
        @endforelse
    </section>

    @can('shifts.create')
        <details class="card visitor-register" @if ($errors->any()) open @endif>
            <summary><x-icon name="plus" :size="16" /> Add shifts</summary>
            <form method="POST" action="{{ route('shifts.store') }}" class="visitor-form">
                @csrf
                <div class="field-row">
                    <label class="field">
                        <span>Person</span>
                        <select name="user_id" required>
                            <option value="">Choose…</option>
                            @foreach ($people as $person)
                                <option value="{{ $person->id }}" @selected((string) old('user_id') === (string) $person->id)>{{ $person->name }}</option>
                            @endforeach
                        </select>
                        @error('user_id') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>From</span>
                        <input type="time" name="start" required value="{{ old('start', '06:00') }}">
                        @error('start') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>To <small>(earlier than From = next day)</small></span>
                        <input type="time" name="end" required value="{{ old('end', '14:00') }}">
                        @error('end') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                </div>
                <fieldset class="day-picks">
                    <legend>Days</legend>
                    @foreach ($days as $day)
                        <label class="check"><input type="checkbox" name="dates[]" value="{{ $day->toDateString() }}" @checked(in_array($day->toDateString(), old('dates', []), true))> {{ $day->format('D j') }}</label>
                    @endforeach
                    @error('dates') <p class="field-error">{{ $message }}</p> @enderror
                </fieldset>
                <div class="field-row field-row-2">
                    <label class="field">
                        <span>Position <small>(optional)</small></span>
                        <input type="text" name="position" maxlength="60" list="shift-positions" value="{{ old('position') }}" placeholder="e.g. Reception">
                        @error('position') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Note <small>(optional)</small></span>
                        <input type="text" name="note" maxlength="200" value="{{ old('note') }}">
                        @error('note') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                </div>
                <datalist id="shift-positions">
                    @foreach ($positions as $position)
                        <option value="{{ $position }}">
                    @endforeach
                </datalist>
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">Add</button>
                </div>
            </form>
        </details>
        @if ($lastWeekCount > 0)
            <form method="POST" action="{{ route('shifts.copy', ['week' => $weekStart->toDateString()]) }}" class="copy-week" data-confirm="Copy last week’s {{ $lastWeekCount }} {{ str('shift')->plural($lastWeekCount) }} into this week? Shifts that would overlap one already planned are skipped.">
                @csrf
                <button type="submit" class="link-btn"><x-icon name="copy" :size="14" /> Copy last week’s {{ $lastWeekCount }} {{ str('shift')->plural($lastWeekCount) }} into this week</button>
            </form>
        @endif
    @endcan

    @if ($rows->isEmpty())
        <div class="empty-state">
            <x-icon name="clock" :size="28" />
            <p><strong>{{ $mine ? 'You have no shifts this week.' : 'No shifts planned this week.' }}</strong></p>
        </div>
    @else
        <div class="card table-scroll">
            <table class="access-table rota">
                <thead>
                    <tr>
                        <th>Person</th>
                        @foreach ($days as $day)
                            <th @class(['is-today' => $day->isToday()]) @if ($day->isToday()) aria-current="date" @endif>{{ $day->format('D') }} <span class="muted">{{ $day->format('j') }}</span></th>
                        @endforeach
                        <th class="rota-hours">Hours</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <th scope="row"><a href="{{ route('directory.show', $row['person']) }}">{{ $row['person']->name }}</a></th>
                            @foreach ($days as $day)
                                <td @class(['is-today' => $day->isToday()])>
                                    @foreach ($row['days'][$day->toDateString()] ?? [] as $shift)
                                        <div @class(['shift-block', 'is-now' => $shift->isNow()]) @if ($shift->note) title="{{ $shift->note }}" @endif>
                                            @php $times = $shift->starts_at->format('H:i').'–'.$shift->ends_at->format('H:i'); @endphp
                                            <span class="shift-times">
                                                @if ($canEdit)
                                                    <a href="{{ route('shifts.edit', $shift) }}">{{ $times }}</a>
                                                @else
                                                    {{ $times }}
                                                @endif
                                                @unless ($shift->ends_at->isSameDay($shift->starts_at))<sup title="Ends the next day">+1</sup>@endunless
                                            </span>
                                            @if ($shift->position)<span class="muted small">{{ $shift->position }}</span>@endif
                                        </div>
                                    @endforeach
                                </td>
                            @endforeach
                            <td class="rota-hours">{{ rtrim(rtrim(number_format($row['hours'], 1), '0'), '.') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
