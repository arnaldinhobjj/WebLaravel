@extends('layouts.app')

@section('title', 'On call')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">On call <x-icon name="clock" :size="26" class="title-icon" /></h2>
            <p class="page-sub">Who to ring out of hours. Each week runs Monday to Sunday.</p>
        </div>
    </div>

    <div class="fire-status">
        <div @class(['card', 'stat-card', 'is-bad' => $current === null])>
            <span class="muted">On call this week</span>
            @if ($current)
                <strong>{{ $current->user->name }}@if ($current->phone) · <a href="tel:{{ preg_replace('/\s+/', '', $current->phone) }}">{{ $current->phone }}</a>@endif</strong>
            @else
                <strong>Nobody is on call this week</strong>
            @endif
        </div>
    </div>

    <div class="card table-scroll">
        <table class="access-table">
            <thead><tr><th>Week</th><th>On call</th><th>Phone</th>@can('on_call.edit')<th></th>@endcan</tr></thead>
            <tbody>
                @foreach ($weeks as $monday)
                    @php
                        $week = $rota->get($monday->toDateString());
                        $past = $monday->lt($thisWeek);
                    @endphp
                    <tr @class(['is-muted' => $past, 'is-current' => $monday->equalTo($thisWeek)])>
                        <td class="nowrap">
                            <strong>{{ $monday->format('j M') }} – {{ $monday->copy()->addDays(6)->format('j M') }}</strong>
                            @if ($monday->equalTo($thisWeek)) <span class="pill status-open">This week</span> @endif
                        </td>
                        <td class="wide-cell">
                            @if ($week)
                                {{ $week->user->name }}@if ($week->note) <br><small class="muted">{{ $week->note }}</small>@endif
                            @else
                                <span @class(['muted' => $past, 'pill pill-fail' => ! $past])>Nobody</span>
                            @endif
                        </td>
                        <td class="nowrap">{{ $week?->phone ?? '' }}</td>
                        @can('on_call.edit')
                            <td class="nowrap">
                                @unless ($past)
                                    <form method="POST" action="{{ route('on-call.assign') }}" class="inline-add on-call-form">
                                        @csrf
                                        <input type="hidden" name="week_starting" value="{{ $monday->toDateString() }}">
                                        <select name="user_id" aria-label="On call the week of {{ $monday->format('j M') }}" required>
                                            <option value="">Choose…</option>
                                            @foreach ($people as $person)
                                                <option value="{{ $person->id }}" @selected($week?->user_id === $person->id)>{{ $person->name }}</option>
                                            @endforeach
                                        </select>
                                        <input type="tel" name="phone" maxlength="30" placeholder="Phone" value="{{ $week?->phone }}" aria-label="Phone">
                                        <button type="submit" class="btn btn-sm">{{ $week ? 'Save' : 'Set' }}</button>
                                    </form>
                                @endunless
                            </td>
                        @endcan
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endsection
